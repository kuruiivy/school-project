
<?php
class Voter {
    private $db;
    private const PASSWORD_MIN_LENGTH = 8;
    private const USER_ID_PREFIX = 'VOT';

    public function __construct() {
        $this->db = Database::getInstance();
    }

    /**
     * Validates all input data for voter registration
     */
    public function validateInput($data) {
        $errors = [];
        
        // Validate name fields
        if (!preg_match("/^[a-zA-Z\s]{2,50}$/", $data['surname'])) {
            $errors[] = "Surname should only contain letters and be between 2-50 characters";
        }
        if (!preg_match("/^[a-zA-Z\s]{2,50}$/", $data['first_name'])) {
            $errors[] = "First name should only contain letters and be between 2-50 characters";
        }
        if (!preg_match("/^[a-zA-Z\s]{2,50}$/", $data['last_name'])) {
            $errors[] = "Last name should only contain letters and be between 2-50 characters";
        }
        
        // Validate ID number
        if (!preg_match("/^[0-9]{8}$/", $data['national_id'])) {
            $errors[] = "Invalid ID number format - must be 8 digits";
        }
        
        // Validate email
        if (!filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
            $errors[] = "Invalid email format";
        }
        
        // Validate phone number (assuming Kenyan format)
        if (!empty($data['phone']) && !preg_match("/^(?:\+254|0)[17]\d{8}$/", $data['phone'])) {
            $errors[] = "Invalid phone number format";
        }
        
        // Validate age
        $birthDate = new DateTime($data['date_of_birth']);
        $today = new DateTime();
        $age = $birthDate->diff($today)->y;
        if ($age < MIN_AGE) {
            $errors[] = "Must be at least " . MIN_AGE . " years old to register";
        }

        // Validate location data
        if (!$this->validateCounty($data['county_id'])) {
            $errors[] = "Invalid county selected";
        }
        if (!$this->validateSubCounty($data['sub_county_id'], $data['county_id'])) {
            $errors[] = "Invalid sub-county selected";
        }
        if (!$this->validatePollingStation($data['polling_station_id'], $data['sub_county_id'])) {
            $errors[] = "Invalid polling station selected";
        }

        // Validate password
        if (strlen($data['password']) < self::PASSWORD_MIN_LENGTH) {
            $errors[] = "Password must be at least " . self::PASSWORD_MIN_LENGTH . " characters";
        }
        
        return $errors;
    }

    /**
     * Validates image upload
     */
    public function validateImage($file) {
        if (empty($file['tmp_name'])) {
            return "Profile image is required";
        }

        if ($file['size'] > MAX_FILE_SIZE) {
            return "File is too large (maximum " . (MAX_FILE_SIZE / 1024 / 1024) . "MB)";
        }
        
        if (!in_array($file['type'], ALLOWED_IMAGE_TYPES)) {
            return "Invalid file type. Allowed types: " . implode(', ', ALLOWED_IMAGE_TYPES);
        }

        // Verify it's actually an image
        if (!getimagesize($file['tmp_name'])) {
            return "Invalid image file";
        }
        
        return null;
    }

    /**
     * Registers a new voter
     */
    public function register($data, $image) {
        try {
            $conn = $this->db->getConnection();
            
            // Generate unique user ID
            $userId = $this->generateUserId();
            
            // Handle image upload
            $imagePath = $this->handleImageUpload($image);
            
            // Hash password
            $hashedPassword = password_hash($data['password'], PASSWORD_DEFAULT);

            // Prepare statement
            $stmt = $conn->prepare("
                INSERT INTO voters (
                    national_id, user_id, surname, first_name, last_name,
                    email, phone, gender, date_of_birth, county_id,
                    sub_county_id, polling_station_id, ward,
                    postal_address, about, profile_image, password
                ) VALUES (
                    ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?
                )
            ");

            $stmt->bind_param(
                "sssssssssiiissss",
                $data['national_id'],
                $userId,
                $data['surname'],
                $data['first_name'],
                $data['last_name'],
                $data['email'],
                $data['phone'],
                $data['gender'],
                $data['date_of_birth'],
                $data['county_id'],
                $data['sub_county_id'],
                $data['polling_station_id'],
                $data['ward'],
                $data['postal_address'],
                $data['about'],
                $imagePath,
                $hashedPassword
            );

            $result = $stmt->execute();
            $stmt->close();

            if ($result) {
                return ['success' => true, 'user_id' => $userId];
            }
            return ['success' => false, 'error' => 'Registration failed'];

        } catch (Exception $e) {
            error_log("Voter registration error: " . $e->getMessage());
            return ['success' => false, 'error' => 'Registration failed due to system error'];
        }
    }

    /**
     * Generates a unique user ID
     */
    private function generateUserId() {
        $timestamp = time();
        $random = mt_rand(1000, 9999);
        return self::USER_ID_PREFIX . $timestamp . $random;
    }

    /**
     * Handles image upload with security measures
     */
    private function handleImageUpload($image) {
        $extension = pathinfo($image['name'], PATHINFO_EXTENSION);
        $newFilename = uniqid('voter_', true) . '.' . $extension;
        $uploadPath = 'uploads/profiles/' . $newFilename;

        if (!move_uploaded_file($image['tmp_name'], $uploadPath)) {
            throw new Exception("Failed to upload image");
        }

        return $uploadPath;
    }

    /**
     * Validates county ID exists
     */
    private function validateCounty($countyId) {
        $stmt = $this->db->getConnection()->prepare("SELECT id FROM county WHERE id = ?");
        $stmt->bind_param("i", $countyId);
        $stmt->execute();
        $result = $stmt->get_result();
        $stmt->close();
        return $result->num_rows > 0;
    }

    /**
     * Validates sub-county belongs to county
     */
    private function validateSubCounty($subCountyId, $countyId) {
        $stmt = $this->db->getConnection()->prepare(
            "SELECT id FROM sub_county WHERE id = ? AND county_id = ?"
        );
        $stmt->bind_param("ii", $subCountyId, $countyId);
        $stmt->execute();
        $result = $stmt->get_result();
        $stmt->close();
        return $result->num_rows > 0;
    }

    /**
     * Validates polling station belongs to sub-county
     */
    private function validatePollingStation($stationId, $subCountyId) {
        $stmt = $this->db->getConnection()->prepare(
            "SELECT id FROM polling_stations WHERE id = ? AND sub_county_id = ?"
        );
        $stmt->bind_param("ii", $stationId, $subCountyId);
        $stmt->execute();
        $result = $stmt->get_result();
        $stmt->close();
        return $result->num_rows > 0;
    }

    /**
     * Checks if a voter exists by national ID or email
     */
    public function voterExists($nationalId, $email) {
        $stmt = $this->db->getConnection()->prepare(
            "SELECT id FROM voters WHERE national_id = ? OR email = ?"
        );
        $stmt->bind_param("ss", $nationalId, $email);
        $stmt->execute();
        $result = $stmt->get_result();
        $stmt->close();
        return $result->num_rows > 0;
    }

    /**
     * Gets voter details by ID
     */
    public function getVoterById($id) {
        $stmt = $this->db->getConnection()->prepare("
            SELECT v.*, c.countyName, sc.subCountyName, ps.station_name
            FROM voters v
            LEFT JOIN county c ON v.county_id = c.id
            LEFT JOIN sub_county sc ON v.sub_county_id = sc.id
            LEFT JOIN polling_stations ps ON v.polling_station_id = ps.id
            WHERE v.id = ?
        ");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $result = $stmt->get_result();
        $voter = $result->fetch_assoc();
        $stmt->close();
        return $voter;
    }
}

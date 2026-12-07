<?php
require_once 'config/db.php';
require_once 'includes/user_helper.php';
session_start();

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    die("Unauthorized access.");
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action']) && $_POST['action'] === 'resend_welcome') {
        header('Content-Type: application/json');
        $id = isset($_POST['id']) ? (int) $_POST['id'] : 0;
        if ($id <= 0) {
            echo json_encode(['success' => false, 'message' => 'Invalid user ID.']);
            exit;
        }

        try {
            $stmt = $pdo->prepare("SELECT name, email, mob_no, role, emp_id FROM users WHERE id = ?");
            $stmt->execute([$id]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$user) {
                echo json_encode(['success' => false, 'message' => 'User not found.']);
                exit;
            }
            if (empty(trim((string) $user['mob_no']))) {
                echo json_encode(['success' => false, 'message' => 'User does not have a mobile number.']);
                exit;
            }

            require_once 'includes/whatsapp_helper.php';
            $waMessage = buildWelcomeWhatsAppMessage(
                $user['name'],
                $user['email'],
                $user['role'],
                $user['emp_id'] ?? null,
                null
            );

            $result = sendWhatsAppMessage($user['mob_no'], $waMessage);
            if ($result === false) {
                echo json_encode(['success' => false, 'message' => 'Failed to send WhatsApp message.']);
            } else {
                echo json_encode(['success' => true, 'message' => 'Welcome message sent to ' . $user['mob_no'] . '!']);
            }
        } catch (PDOException $e) {
            echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
        }
        exit;
    }

    // Ensure date_of_joining column exists in the users table
    try {
        $pdo->query("SELECT date_of_joining FROM users LIMIT 1");
    } catch (Exception $e) {
        $pdo->exec("ALTER TABLE users ADD COLUMN date_of_joining DATE NULL");
    }

    $id = (int) $_POST['id'];
    $name = trim($_POST['name']);
    $email = trim($_POST['email']);
    $mob_no = trim($_POST['mob_no']);
    $dob = $_POST['dob'];
    $date_of_joining = !empty($_POST['date_of_joining']) ? $_POST['date_of_joining'] : null;
    $role = $_POST['role'];
    $status = $_POST['status'] ?? 'active';
    $department = 'General'; // Default for now
    $emp_id = ($role === 'admin') ? null : trim($_POST['emp_id'] ?? '');
    if ($id === 0 && $role !== 'admin' && $emp_id === '') {
        $emp_id = getNextEmployeeId($pdo);
    }
    $raw_password = $_POST['password'];

    // Validation
    if (empty($name) || empty($email) || empty($mob_no) || empty($dob)) {
        header("Location: manage_users.php?error=All fields are required.");
        exit;
    }

    if (!preg_match('/^(19\d{2}|20\d{2})-\d{2}-\d{2}$/', $dob)) {
        header("Location: manage_users.php?error=Please enter a valid Date of Birth with a 4-digit year.");
        exit;
    }
    if ($date_of_joining !== null && !preg_match('/^(19\d{2}|20\d{2})-\d{2}-\d{2}$/', $date_of_joining)) {
        header("Location: manage_users.php?error=Please enter a valid Date of Joining with a 4-digit year.");
        exit;
    }

    try {
        if ($id > 0) {
            // Fetch old user details for comparison
            $oldStmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
            $oldStmt->execute([$id]);
            $oldUser = $oldStmt->fetch();

            $updatedFields = [];
            if ($oldUser['name'] !== $name)
                $updatedFields[] = "Name";
            if ($oldUser['email'] !== $email)
                $updatedFields[] = "Email";
            if ($oldUser['mob_no'] !== $mob_no)
                $updatedFields[] = "Mobile Number";
            if ($oldUser['dob'] !== $dob)
                $updatedFields[] = "Date of Birth";
            if ($oldUser['role'] !== $role)
                $updatedFields[] = "Role";
            if ($oldUser['status'] !== $status)
                $updatedFields[] = "Status";
            if ($oldUser['emp_id'] !== $emp_id)
                $updatedFields[] = "Employee ID";
            if ($oldUser['date_of_joining'] !== $date_of_joining)
                $updatedFields[] = "Date of Joining";
            if (!empty($raw_password))
                $updatedFields[] = "Password";

            // UPDATE
            if (!empty($raw_password)) {
                if (strlen($raw_password) < 6) {
                    header("Location: manage_users.php?error=Password must be at least 6 characters.");
                    exit;
                }
                $password = password_hash($raw_password, PASSWORD_DEFAULT);
                $stmt = $pdo->prepare("UPDATE users SET name = ?, email = ?, mob_no = ?, dob = ?, role = ?, status = ?, emp_id = ?, password = ?, date_of_joining = ? WHERE id = ?");
                $stmt->execute([$name, $email, $mob_no, $dob, $role, $status, $emp_id, $password, $date_of_joining, $id]);
            } else {
                $stmt = $pdo->prepare("UPDATE users SET name = ?, email = ?, mob_no = ?, dob = ?, role = ?, status = ?, emp_id = ?, date_of_joining = ? WHERE id = ?");
                $stmt->execute([$name, $email, $mob_no, $dob, $role, $status, $emp_id, $date_of_joining, $id]);
            }

            // Send WhatsApp Message for Update
            require_once 'includes/whatsapp_helper.php';
            $waMessage = "🔔 *Profile Update Notice* 🔔\n\n";
            $waMessage .= "Hello *" . $name . "*,\n\n";
            $waMessage .= "Your profile information has been updated by the Admin.\n\n";

            if (!empty($updatedFields)) {
                $waMessage .= "🔄 *Updated Fields:* " . implode(", ", $updatedFields) . "\n\n";
            }

            $waMessage .= "📋 *All Current Account Details:*\n";
            $waMessage .= "Name: " . $name . "\n";
            $waMessage .= "Email: " . $email . "\n";
            $waMessage .= "Mobile: " . $mob_no . "\n";
            $waMessage .= "Role: " . ucfirst($role) . "\n";
            $waMessage .= "Status: " . ucfirst($status) . "\n";
            if (!empty($dob)) {
                $waMessage .= "DOB: " . date('d M Y', strtotime($dob)) . "\n";
            }
            if (!empty($date_of_joining)) {
                $waMessage .= "Date of Joining: " . date('d M Y', strtotime($date_of_joining)) . "\n";
            }
            if (!empty($emp_id)) {
                $waMessage .= "Employee ID: " . $emp_id . "\n";
            }
            if (!empty($raw_password)) {
                $waMessage .= "New Password: " . $raw_password . "\n";
            }
            $waMessage .= "\nIf you have any questions, please contact the Admin.";

            sendWhatsAppMessage($mob_no, $waMessage);

            header("Location: manage_users.php?success=User updated successfully.");
        } else {
            // INSERT
            if (empty($raw_password) || strlen($raw_password) < 6) {
                header("Location: manage_users.php?error=Password must be at least 6 characters.");
                exit;
            }
            $password = password_hash($raw_password, PASSWORD_DEFAULT);
            $stmt = $pdo->prepare("INSERT INTO users (name, email, mob_no, dob, role, status, password, emp_id, department, date_of_joining) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->execute([$name, $email, $mob_no, $dob, $role, $status, $password, $emp_id, $department, $date_of_joining]);

            // Send Welcome WhatsApp Message
            require_once 'includes/whatsapp_helper.php';
            $waMessage = buildWelcomeWhatsAppMessage($name, $email, $role, $emp_id, $raw_password);

            sendWhatsAppMessage($mob_no, $waMessage);

            header("Location: manage_users.php?success=User created successfully.");
        }
    } catch (PDOException $e) {
        if ($e->getCode() == 23000) {
            header("Location: manage_users.php?error=Email or Employee ID already exists.");
        } else {
            header("Location: manage_users.php?error=" . urlencode($e->getMessage()));
        }
    }
    exit;
} else {
    header("Location: manage_users.php");
    exit;
}

<?php
// includes/whatsapp_helper.php

function sendWhatsAppMessage($phone, $message)
{
    $url = "https://wa.rslsolution.com/backend-php/public/unofficial/send-message";
    $accessToken = "eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9.eyJzdWIiOiI1IiwidXNlcl9pZCI6NSwiZW1haWwiOiJyc2wucHJhdGlrMjdAZ21haWwuY29tIiwicm9sZSI6InVzZXIiLCJleHAiOjQ5NTAyMjE4NjZ9.r9s9wcG67FOIkplchlZ402284jT-l0vViZabaQGmSwA";
    $deviceId = "14bfeb08-2d0f-43c8-9c7c-7bbc86974d9c";
    $deviceName = "HRM";

    // Format phone number (ensure country code, assumes India +91 if 10 digits)
    $phone = preg_replace('/[^0-9]/', '', $phone);
    if (strlen($phone) == 10) {
        $phone = "91" . $phone;
    }

    $data = [
        'device_id' => $deviceId,
        'device_name' => $deviceName,
        'receiver_number' => $phone,
        'message' => $message
    ];

    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_ENCODING, "");
    curl_setopt($ch, CURLOPT_MAXREDIRS, 10);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    curl_setopt($ch, CURLOPT_HTTP_VERSION, CURL_HTTP_VERSION_1_1);
    curl_setopt($ch, CURLOPT_CUSTOMREQUEST, "POST");
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        "Authorization: Bearer " . $accessToken,
        "Content-Type: application/json"
    ]);

    $response = curl_exec($ch);
    $err = curl_error($ch);
    curl_close($ch);

    if ($err) {
        error_log("WhatsApp Error: " . $err);
        return false;
    }
    return json_decode($response, true);
}

function broadcastWhatsAppMessageToAllUsers($message)
{
    global $pdo;
    if (!isset($pdo) || $pdo === null) {
        try {
            require_once __DIR__ . '/../config/db.php';
        } catch (Exception $e) {
            return;
        }
    }
    if (!isset($pdo) || $pdo === null) {
        return;
    }

    try {
        try {
            // Check if status column exists
            $pdo->query("SELECT status FROM users LIMIT 1");
            $stmt = $pdo->query("SELECT name, mob_no FROM users WHERE status = 'active' AND mob_no IS NOT NULL AND mob_no != ''");
        } catch (Exception $e) {
            $stmt = $pdo->query("SELECT name, mob_no FROM users WHERE mob_no IS NOT NULL AND mob_no != ''");
        }
        $users = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($users as $user) {
            sendWhatsAppMessage($user['mob_no'], "Hello *" . $user['name'] . "*,\n\n" . $message);
        }
    } catch (Exception $e) {
        error_log("Broadcast WhatsApp Error: " . $e->getMessage());
    }
}

function buildWelcomeWhatsAppMessage($name, $email, $role, $emp_id = null, $raw_password = null)
{
    $waMessage = "🎉 *Welcome to RSL Solution Pvt Ltd!* 🎉\n\n";
    $waMessage .= "Hello *" . $name . "*,\n\n";
    $waMessage .= "Your account has been successfully created. Below are your login credentials and important links to get started:\n\n";
    $waMessage .= "🔐 *Your Account Details:*\n";
    $waMessage .= "Email: " . $email . "\n";
    $waMessage .= "Role: " . ucfirst($role) . "\n";
    if (!empty($emp_id)) {
        $waMessage .= "Employee ID: " . $emp_id . "\n";
    }
    if (!empty($raw_password)) {
        $waMessage .= "Password: " . $raw_password . "\n\n";
    } else {
        $waMessage .= "Password: (Use your existing password)\n\n";
    }

    $waMessage .= "🌐 *HRM Portal Login:*\n";
    $waMessage .= "https://hrm.rslsolution.com/\n";
    $waMessage .= "(Please login )\n\n";

    $waMessage .= "💬 *Internal Communication (Slack):*\n";
    $waMessage .= "https://join.slack.com/t/rslsolution/shared_invite/zt-403mvpn2s-Vw_blOermF7Jgh60p6QK6Q\n\n";

    $waMessage .= "We are thrilled to have you on board! Let us know if you need any assistance.";

    return $waMessage;
}

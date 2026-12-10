<?php
/**
 * Notification helpers: in-app notifications + email delivery.
 *
 * Email delivery resolution:
 *   1. If SMTP is configured on the Email Settings page (and enabled) -> PHPMailer/SMTP
 *   2. Otherwise -> PHP mail() with the configured From address
 */

/**
 * Load saved email settings from the email_settings table (cached per request).
 *
 * @param mysqli|null $conn
 * @return array
 */
function getEmailSettings($conn = null) {
    static $settings = null;
    if ($settings !== null) {
        return $settings;
    }

    $settings = [];
    if (!$conn instanceof mysqli) {
        $conn = $GLOBALS['conn'] ?? null;
    }

    if ($conn instanceof mysqli) {
        $result = $conn->query("SELECT setting_key, setting_value FROM email_settings");
        if ($result) {
            while ($row = $result->fetch_assoc()) {
                $settings[$row['setting_key']] = $row['setting_value'];
            }
        }
    }

    return $settings;
}

/**
 * True when the Email Settings page has usable SMTP credentials.
 */
function smtpIsConfigured($settings) {
    return !empty($settings['smtp_host'])
        && !empty($settings['smtp_username'])
        && !empty($settings['smtp_password'])
        && (($settings['email_enabled'] ?? 'yes') !== 'no');
}

/**
 * Load the vendored PHPMailer library (repo root /PHPMailer/src).
 *
 * @return bool
 */
function loadPhpMailer() {
    static $loaded = null;
    if ($loaded !== null) {
        return $loaded;
    }

    $base = dirname(__DIR__) . '/../PHPMailer/src/';
    if (!file_exists($base . 'PHPMailer.php')) {
        $loaded = false;
        return false;
    }

    require_once $base . 'Exception.php';
    require_once $base . 'PHPMailer.php';
    require_once $base . 'SMTP.php';

    $loaded = class_exists('PHPMailer\PHPMailer\PHPMailer');
    return $loaded;
}

/**
 * Send an email through SMTP using PHPMailer.
 *
 * @return bool
 */
function sendSmtpEmail($to, $subject, $body, $settings) {
    if (!loadPhpMailer()) {
        error_log("PHPMailer not found at PHPMailer/src - falling back is not possible here");
        return false;
    }

    $mail = new \PHPMailer\PHPMailer\PHPMailer(true);

    try {
        $mail->isSMTP();
        $mail->Host       = $settings['smtp_host'];
        $mail->SMTPAuth   = true;
        $mail->Username   = $settings['smtp_username'];
        $mail->Password   = $settings['smtp_password'];
        $mail->Port       = (int) ($settings['smtp_port'] ?: 587);
        $mail->SMTPSecure = ($mail->Port === 465) ? 'ssl' : 'tls';
        $mail->CharSet    = 'UTF-8';
        $mail->Timeout    = 20;

        $fromEmail = $settings['from_email'] ?: $settings['smtp_username'];
        $fromName  = $settings['from_name'] ?: 'Laundry Management System';
        $mail->setFrom($fromEmail, $fromName);
        $mail->addAddress($to);

        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body    = $body;
        $mail->AltBody = strip_tags($body);

        $mail->send();
        return true;
    } catch (\Exception $e) {
        error_log("SMTP send failed for {$to}: " . $e->getMessage());
        return false;
    }
}

/**
 * Send an HTML email (SMTP when configured, otherwise PHP mail()).
 *
 * @return bool
 */
function sendEmailNotification($to, $subject, $body, $conn = null) {
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
        error_log("Email skipped - invalid recipient: " . (is_string($to) ? $to : ''));
        return false;
    }

    $settings = getEmailSettings($conn);

    if (smtpIsConfigured($settings)) {
        return sendSmtpEmail($to, $subject, $body, $settings);
    }

    // Fallback: PHP mail()
    $fromEmail = $settings['from_email'] ?? '';
    $fromName  = $settings['from_name'] ?? 'Laundry Management System';

    $headers  = "MIME-Version: 1.0\r\n";
    $headers .= "Content-type: text/html; charset=UTF-8\r\n";
    if (filter_var($fromEmail, FILTER_VALIDATE_EMAIL)) {
        $headers .= 'From: ' . sprintf('=?UTF-8?B?%s?=', base64_encode($fromName)) . " <{$fromEmail}>\r\n";
    }

    return @mail($to, $subject, $body, $headers);
}

function sendNotification($conn, $user_id, $type, $title, $message, $link = null) {
    $stmt = $conn->prepare("
        INSERT INTO notifications (user_id, type, title, message, link, is_read, created_at) 
        VALUES (?, ?, ?, ?, ?, 0, NOW())
    ");
    
    if (!$stmt) {
        error_log("Failed to prepare notification: " . $conn->error);
        return false;
    }
    
    $stmt->bind_param('issss', $user_id, $type, $title, $message, $link);
    $result = $stmt->execute();
    $stmt->close();
    
    return $result;
}

function notifyNewOrder($conn, $order_id, $customer_name, $total_cost) {
    $admins = $conn->query("SELECT id, email, name FROM users WHERE role = 'admin'");
    
    while ($admin = $admins->fetch_assoc()) {
        sendNotification(
            $conn,
            $admin['id'],
            'order',
            'New Order Received',
            "Order #$order_id from $customer_name - Total: ₱" . number_format($total_cost, 2),
            'manage_orders.php'
        );
        
        sendEmailNotification(
            $admin['email'],
            "New Order #$order_id",
            "<p>Hello {$admin['name']},</p>
             <p>New order received from <strong>" . htmlspecialchars($customer_name) . "</strong></p>
             <p>Order #: $order_id</p>
             <p>Total: ₱" . number_format($total_cost, 2) . "</p>",
            $conn
        );
    }
    
    return true;
}

function testEmailSending($email, $name, $conn = null) {
    $subject = "Test Email from Laundry System";
    $body = "
        <h2>Test Email</h2>
        <p>Hello $name,</p>
        <p>This is a test email from your Laundry Management System.</p>
        <p>If you received this, your email configuration is working!</p>
        <p><strong>Sent at:</strong> " . date('F d, Y h:i A') . "</p>
    ";
    
    return sendEmailNotification($email, $subject, $body, $conn);
}

function notifyCustomerStatusChange($conn, $order_id, $user_id, $new_status) {
    return sendNotification(
        $conn,
        $user_id,
        'order',
        "Order #$order_id Status Updated",
        "Your order status has been changed to: $new_status",
        '../user/order_status.php'
    );
}

function notifyCustomerPaymentReceived($conn, $order_id, $user_id, $amount) {
    return sendNotification(
        $conn,
        $user_id,
        'payment',
        "Payment Received - Order #$order_id",
        "We have received your payment of ₱" . number_format($amount, 2),
        '../user/order_status.php'
    );
}

function buildEmailTemplate($data) {
    $greeting = $data['greeting'] ?? 'Customer';
    $subject = $data['subject'] ?? 'Notification';
    $body = $data['body'] ?? '';
    $cta_text = $data['cta_text'] ?? '';
    $cta_link = $data['cta_link'] ?? '';
    
    return "
        <div style='font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto; padding: 20px;'>
            <h2 style='color: #2563eb;'>$subject</h2>
            <p>Hello <strong>$greeting</strong>,</p>
            $body
            " . ($cta_link ? "<p style='text-align: center; margin: 30px 0;'>
                <a href='$cta_link' style='background: #2563eb; color: white; padding: 12px 24px; text-decoration: none; border-radius: 8px; font-weight: 600;'>$cta_text</a>
            </p>" : "") . "
            <hr style='border: 1px solid #e5e7eb; margin: 30px 0;'>
            <p style='color: #6b7280; font-size: 13px;'>© " . date('Y') . " Laundry Management System. All rights reserved.</p>
        </div>
    ";
}

?>

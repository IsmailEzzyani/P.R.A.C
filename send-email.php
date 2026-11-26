<?php
/**
 * PHPMailer standalone integration
 * Download PHPMailer from: https://github.com/PHPMailer/PHPMailer/archive/refs/tags/v6.9.1.zip
 * 
 * For now, using a lightweight SMTP implementation without external dependencies
 */

require_once "config.php";

// Email configuration from environment variables
define('SMTP_HOST', getenv('MAIL_HOST') ?: 'smtp.gmail.com');
define('SMTP_PORT', getenv('MAIL_PORT') ?: 587);
define('SMTP_USERNAME', getenv('MAIL_USERNAME') ?: '');
define('SMTP_PASSWORD', getenv('MAIL_PASSWORD') ?: '');
define('SMTP_FROM_EMAIL', getenv('MAIL_FROM_EMAIL') ?: 'no-reply@prac.com');
define('SMTP_FROM_NAME', getenv('MAIL_FROM_NAME') ?: 'PRAC Support');
define('SMTP_DEBUG', getenv('APP_ENV') === 'development');

/**
 * Send email using SMTP
 * 
 * @param string $to Recipient email address
 * @param string $subject Email subject
 * @param string $htmlBody HTML email body
 * @param string $textBody Plain text email body (optional)
 * @return array ['success' => bool, 'message' => string, 'debug' => string]
 */
function sendEmail($to, $subject, $htmlBody, $textBody = '')
{
    // Check if PHPMailer is available
    $phpmailerPath = __DIR__ . '/vendor/phpmailer/phpmailer/src/PHPMailer.php';

    if (file_exists($phpmailerPath)) {
        return sendEmailWithPHPMailer($to, $subject, $htmlBody, $textBody);
    } else {
        // Fallback: Use basic PHP mail() with better formatting
        return sendEmailFallback($to, $subject, $htmlBody, $textBody);
    }
}

/**
 * Send email using PHPMailer (if available)
 */
function sendEmailWithPHPMailer($to, $subject, $htmlBody, $textBody)
{
    require_once __DIR__ . '/vendor/phpmailer/phpmailer/src/Exception.php';
    require_once __DIR__ . '/vendor/phpmailer/phpmailer/src/PHPMailer.php';
    require_once __DIR__ . '/vendor/phpmailer/phpmailer/src/SMTP.php';

    $mail = new PHPMailer\PHPMailer\PHPMailer(true);

    try {
        // Server settings
        if (SMTP_DEBUG) {
            $mail->SMTPDebug = 2;
            $mail->Debugoutput = function ($str, $level) {
                error_log("SMTP Debug: $str");
            };
        }

        $mail->isSMTP();
        $mail->Host = SMTP_HOST;
        $mail->SMTPAuth = true;
        $mail->Username = SMTP_USERNAME;
        $mail->Password = SMTP_PASSWORD;
        $mail->SMTPSecure = PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port = SMTP_PORT;

        // Recipients
        $mail->setFrom(SMTP_FROM_EMAIL, SMTP_FROM_NAME);
        $mail->addAddress($to);
        $mail->addReplyTo(SMTP_FROM_EMAIL, SMTP_FROM_NAME);

        // Content
        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body = $htmlBody;
        $mail->AltBody = $textBody ?: strip_tags($htmlBody);

        $mail->send();

        return [
            'success' => true,
            'message' => 'Email sent successfully',
            'debug' => 'Used PHPMailer'
        ];
    } catch (Exception $e) {
        return [
            'success' => false,
            'message' => 'Email could not be sent',
            'debug' => "PHPMailer Error: {$mail->ErrorInfo}"
        ];
    }
}

/**
 * Fallback email sending (shows instructions to set up SMTP)
 */
function sendEmailFallback($to, $subject, $htmlBody, $textBody)
{
    // Try to use built-in mail() function first
    $headers = "From: " . SMTP_FROM_NAME . " <" . SMTP_FROM_EMAIL . ">\r\n";
    $headers .= "Reply-To: " . SMTP_FROM_EMAIL . "\r\n";
    $headers .= "MIME-Version: 1.0\r\n";
    $headers .= "Content-Type: text/html; charset=UTF-8\r\n";

    if (@mail($to, $subject, $htmlBody, $headers)) {
        return [
            'success' => true,
            'message' => 'Email sent using PHP mail()',
            'debug' => 'Email sent. In production, consider configuring SMTP credentials + download PHPMailer.'
        ];
    }

    // In development, log the email instead of sending if mail() fails
    if (SMTP_DEBUG) {
        $logMessage = "\n=== EMAIL LOG ===\n";
        $logMessage .= "To: $to\n";
        $logMessage .= "Subject: $subject\n";
        $logMessage .= "HTML Body:\n$htmlBody\n";
        $logMessage .= "================\n";
        error_log($logMessage);

        return [
            'success' => true,
            'message' => 'Email logged (development mode)',
            'debug' => 'Email logged to PHP error log. In production, configure SMTP credentials + download PHPMailer.',
            'dev_html' => $htmlBody
        ];
    }

    // For production, return error with instructions
    return [
        'success' => false,
        'message' => 'Email service not configured',
        'debug' => 'PHPMailer not found and mail() failed.'
    ];
}

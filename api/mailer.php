<?php
/**
 * Simple SMTP Mailer Utility
 * Provides a lightweight alternative to PHPMailer for simple deployments.
 */

require_once 'smtp_config.php';

function send_smtp_email($to, $subject, $body)
{
    $timeout = 10;
    $localhost = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $newLine = "\r\n";

    try {
        if (SMTP_SECURE && !extension_loaded('openssl')) {
            throw new Exception("PHP 'openssl' extension is not enabled. SSL/TLS connections require it.");
        }

        $secure = (SMTP_SECURE === 'ssl') ? 'ssl://' : '';

        // Setup stream context to ignore certificate errors (common on local servers)
        $context = stream_context_create([
            'ssl' => [
                'verify_peer' => false,
                'verify_peer_name' => false,
                'allow_self_signed' => true
            ]
        ]);

        $socket = @stream_socket_client($secure . SMTP_HOST . ":" . SMTP_PORT, $errno, $errstr, $timeout, STREAM_CLIENT_CONNECT, $context);

        if (!$socket) {
            $errorMsg = "Connection failed to " . $secure . SMTP_HOST . ":" . SMTP_PORT;
            if ($errstr)
                $errorMsg .= " - $errstr ($errno)";
            else
                $errorMsg .= " (Check your firewall or PHP OpenSSL extension)";
            throw new Exception($errorMsg);
        }

        $read = function ($socket) use ($newLine) {
            $data = "";
            while ($line = fgets($socket, 515)) {
                $data .= $line;
                if (substr($line, 3, 1) == " ")
                    break;
            }
            return $data;
        };

        $read($socket); // Catch greeting

        // EHLO
        fwrite($socket, "EHLO $localhost" . $newLine);
        $read($socket);

        if (SMTP_SECURE === 'tls') {
            fwrite($socket, "STARTTLS" . $newLine);
            $read($socket);
            if (!stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                throw new Exception("STARTTLS failed");
            }
            fwrite($socket, "EHLO $localhost" . $newLine);
            $read($socket);
        }

        if (SMTP_AUTH) {
            fwrite($socket, "AUTH LOGIN" . $newLine);
            $read($socket);
            fwrite($socket, base64_encode(SMTP_USER) . $newLine);
            $read($socket);
            fwrite($socket, base64_encode(SMTP_PASS) . $newLine);
            $read($socket);
        }

        fwrite($socket, "MAIL FROM: <" . SMTP_USER . ">" . $newLine);
        $read($socket);
        fwrite($socket, "RCPT TO: <$to>" . $newLine);
        $read($socket);
        fwrite($socket, "DATA" . $newLine);
        $read($socket);

        $headers = "To: <$to>" . $newLine;
        $headers .= "From: " . SMTP_FROM_NAME . " <" . SMTP_FROM_EMAIL . ">" . $newLine;
        $headers .= "Subject: $subject" . $newLine;
        $headers .= "MIME-Version: 1.0" . $newLine;
        $headers .= "Content-Type: text/html; charset=UTF-8" . $newLine;

        fwrite($socket, $headers . $newLine . $body . $newLine . "." . $newLine);
        $read($socket);
        fwrite($socket, "QUIT" . $newLine);
        fclose($socket);
        return true;
    } catch (Exception $e) {
        file_put_contents(__DIR__ . '/mail_log.txt', date('[Y-m-d H:i:s] ') . "SMTP ERROR: " . $e->getMessage() . "\n", FILE_APPEND);
        return false;
    }
}
?>
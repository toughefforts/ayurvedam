<?php

require_once __DIR__ . '/../mail/PHPMailer.php';
require_once __DIR__ . '/../mail/SMTP.php';
require_once __DIR__ . '/../mail/Exception.php';
require_once __DIR__ . '/env.php';

use PHPMailer\PHPMailer\Exception;
use PHPMailer\PHPMailer\PHPMailer;

function ayurvedam_mail_config() {
    static $config = null;

    if ($config !== null) {
        return $config;
    }

    $config = [
        'from_email' => AyurVedamEnv::get('MAIL_FROM_EMAIL', 'no-reply@ayurvedam.local'),
        'from_name' => AyurVedamEnv::get('MAIL_FROM_NAME', 'AyurVedam'),
        'reply_to' => AyurVedamEnv::get('MAIL_REPLY_TO', 'support@ayurvedam.local'),
        'smtp' => [
            'enabled' => AyurVedamEnv::get('MAIL_SMTP_ENABLED', 'false') === 'true',
            'host' => AyurVedamEnv::get('MAIL_SMTP_HOST', ''),
            'port' => (int) AyurVedamEnv::get('MAIL_SMTP_PORT', '587'),
            'username' => AyurVedamEnv::get('MAIL_SMTP_USERNAME', ''),
            'password' => AyurVedamEnv::get('MAIL_SMTP_PASSWORD', ''),
            'encryption' => AyurVedamEnv::get('MAIL_SMTP_ENCRYPTION', 'tls'),
        ],
    ];

    // Keep the legacy config file as an environment-backed compatibility layer.
    $configPath = __DIR__ . '/../config/mail.php';
    if (is_file($configPath)) {
        $loaded = require $configPath;
        if (is_array($loaded)) {
            $config = array_replace_recursive($config, $loaded);
            return $config;
        }
    }

    return $config;
}

function send_ayurvedam_mail($toEmail, $toName, $subject, $htmlBody, $plainBody = '') {
    $mailConfig = ayurvedam_mail_config();
    $mailer = new PHPMailer(true);

    try {
        $mailer->CharSet = 'UTF-8';

        if (!empty($mailConfig['smtp']['enabled'])) {
            $mailer->isSMTP();
            $mailer->Host = $mailConfig['smtp']['host'];
            $mailer->Port = (int) ($mailConfig['smtp']['port'] ?? 587);
            $mailer->SMTPAuth = true;
            $mailer->Username = (string) ($mailConfig['smtp']['username'] ?? '');
            $mailer->Password = (string) ($mailConfig['smtp']['password'] ?? '');

            $encryption = strtolower((string) ($mailConfig['smtp']['encryption'] ?? 'tls'));
            if ($encryption === 'ssl') {
                $mailer->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
            } elseif ($encryption === 'tls') {
                $mailer->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
            }
        } else {
            $mailer->isMail();
        }

        $fromEmail = (string) ($mailConfig['from_email'] ?? 'no-reply@ayurvedam.local');
        $fromName = (string) ($mailConfig['from_name'] ?? 'AyurVedam');
        $replyTo = (string) ($mailConfig['reply_to'] ?? $fromEmail);

        $mailer->setFrom($fromEmail, $fromName);
        $mailer->addAddress($toEmail, $toName ?: $toEmail);
        $mailer->addReplyTo($replyTo, $fromName);
        $mailer->isHTML(true);
        $mailer->Subject = $subject;
        $mailer->Body = $htmlBody;
        $mailer->AltBody = $plainBody !== '' ? $plainBody : strip_tags(str_replace(['<br>', '<br/>', '<br />'], PHP_EOL, $htmlBody));

        return $mailer->send();
    } catch (Exception $exception) {
        error_log('Mailer error: ' . $exception->getMessage());
        return false;
    }
}

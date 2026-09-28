<?php
// Gmail SMTP test (SwiftMailer). Delete this file after testing.
require __DIR__.'/vendor/autoload.php';

$user = 'mototrackgps@gmail.com';
$pass = 'zocerizbyxhmwhrr';   // 16 letters, no spaces
$to   = 'dsfghs166@gmail.com';

try {
    $transport = (new Swift_SmtpTransport('smtp.gmail.com', 587, 'tls'))
        ->setUsername($user)
        ->setPassword($pass);

        echo "Password length: " . strlen($pass) . "\n";

    $mailer = new Swift_Mailer($transport);

    $message = (new Swift_Message('MotoTrack SMTP test'))
        ->setFrom([$user => 'MotoTrack'])
        ->setTo([$to])
        ->setBody('Gmail SMTP works.');

    $sent = $mailer->send($message);
    echo $sent ? "OK - email sent\n" : "FAILED - not sent\n";
} catch (Throwable $e) {
    echo "FAILED: " . $e->getMessage() . "\n";
}

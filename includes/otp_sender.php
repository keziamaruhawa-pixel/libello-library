<?php
/**
 * includes/otp_sender.php — mengirim kode OTP lewat EMAIL atau WHATSAPP.
 *
 * Kenapa lewat HTTP API, bukan mail()/SMTP: di Railway fungsi mail() tidak punya mail server, dan port SMTP
 * umumnya diblokir. API berbasis HTTPS (port 443) selalu bisa dipakai.
 *
 * Semua pengaturan dibaca dari Environment Variables Railway (atau konstanta di .env.php untuk lokal):
 *
 *   EMAIL  (pilih salah satu penyedia; yang kuncinya terisi dipakai)
 *     BREVO_API_KEY     → https://www.brevo.com  (gratis 300 email/hari, cukup verifikasi 1 email pengirim)
 *     RESEND_API_KEY    → https://resend.com     (perlu domain terverifikasi untuk kirim ke semua orang)
 *     MAIL_FROM_EMAIL   → alamat pengirim (harus terverifikasi di penyedia), mis. noreply@domainmu.com
 *     MAIL_FROM_NAME    → (opsional) default "Libello Library"
 *
 *   WHATSAPP
 *     FONNTE_TOKEN      → https://fonnte.com (hubungkan 1 nomor WA sebagai pengirim, ambil token device)
 *
 *   OPSIONAL (untuk pengujian): OTP_BREVO_URL, OTP_RESEND_URL, OTP_FONNTE_URL mengganti alamat API.
 *
 * Setiap fungsi mengembalikan [bool berhasil, string pesan_untuk_log]. Pesan error TIDAK ditampilkan ke pengguna.
 */
if (!function_exists('otp_cfg')) {

function otp_cfg(string $name, string $default = ''): string {
    $v = getenv($name);
    if ($v !== false && $v !== '') return (string)$v;
    if (defined($name)) return (string)constant($name);
    return $default;
}

/** Nomor HP → format 08xxxxxxxxxx (menerima 08…, 628…, +62 8…, 8…). */
function otp_phone_local(?string $p): string {
    $d = preg_replace('/\D+/', '', (string)$p);
    if ($d === '') return '';
    if (strpos($d, '62') === 0) $d = '0' . substr($d, 2);
    elseif ($d[0] !== '0')      $d = '0' . $d;
    return $d;
}

function otp_looks_like_email(string $s): bool {
    return filter_var($s, FILTER_VALIDATE_EMAIL) !== false;
}

/** Penyedia mana yang sudah dikonfigurasi? ['email'=>bool, 'whatsapp'=>bool] */
function otp_channels_ready(): array {
    return [
        'email'    => otp_cfg('MAIL_FROM_EMAIL') !== '' && (otp_cfg('BREVO_API_KEY') !== '' || otp_cfg('RESEND_API_KEY') !== ''),
        'whatsapp' => otp_cfg('FONNTE_TOKEN') !== '',
    ];
}

/** POST sederhana. Return [kodeHTTP, body] (kodeHTTP 0 = gagal koneksi). */
function otp_http_post(string $url, array $headers, string $body): array {
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $body,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 6,
            CURLOPT_TIMEOUT        => 12,
        ]);
        $res  = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err  = curl_error($ch);
        curl_close($ch);
        return [$res === false ? 0 : $code, $res === false ? $err : (string)$res];
    }
    $ctx = stream_context_create(['http' => [
        'method' => 'POST', 'header' => implode("\r\n", $headers), 'content' => $body,
        'timeout' => 12, 'ignore_errors' => true,
    ]]);
    $res = @file_get_contents($url, false, $ctx);
    $code = 0;
    if (!empty($http_response_header[0]) && preg_match('~\s(\d{3})\s~', $http_response_header[0], $m)) $code = (int)$m[1];
    return [$res === false ? 0 : $code, $res === false ? 'connection failed' : (string)$res];
}

function otp_send_email(string $to, string $name, string $code, int $minutes = 5): array {
    if (!otp_looks_like_email($to)) return [false, 'invalid email'];
    $from     = otp_cfg('MAIL_FROM_EMAIL');
    $fromName = otp_cfg('MAIL_FROM_NAME', 'Libello Library');
    if ($from === '') return [false, 'MAIL_FROM_EMAIL not set'];

    $subject = "Your Libello verification code: {$code}";
    $text    = "Hello {$name},\n\nYour Libello password reset code is: {$code}\nIt expires in {$minutes} minutes.\n\n"
             . "If you did not request this, you can ignore this email — your password stays unchanged.\n\n- Libello Library";
    $html    = '<div style="font-family:Arial,sans-serif;max-width:460px;margin:auto;padding:24px;border:1px solid #e6dcc2;border-radius:12px;background:#fffdf8">'
             . '<h2 style="color:#3e1627;margin:0 0 8px">Libello Library</h2>'
             . '<p style="color:#4d2234">Hello <strong>' . htmlspecialchars($name) . '</strong>, use this code to reset your password:</p>'
             . '<p style="font-size:32px;letter-spacing:8px;font-weight:700;color:#61263f;text-align:center;margin:18px 0">' . htmlspecialchars($code) . '</p>'
             . '<p style="color:#6f4e5c;font-size:13px">It expires in ' . (int)$minutes . ' minutes. If you did not request this, ignore this email — your password stays unchanged.</p></div>';

    if (otp_cfg('BREVO_API_KEY') !== '') {
        [$c, $r] = otp_http_post(
            otp_cfg('OTP_BREVO_URL', 'https://api.brevo.com/v3/smtp/email'),
            ['accept: application/json', 'content-type: application/json', 'api-key: ' . otp_cfg('BREVO_API_KEY')],
            json_encode(['sender' => ['name' => $fromName, 'email' => $from], 'to' => [['email' => $to]],
                         'subject' => $subject, 'htmlContent' => $html, 'textContent' => $text])
        );
        return [$c >= 200 && $c < 300, "brevo HTTP $c " . substr($r, 0, 200)];
    }
    if (otp_cfg('RESEND_API_KEY') !== '') {
        [$c, $r] = otp_http_post(
            otp_cfg('OTP_RESEND_URL', 'https://api.resend.com/emails'),
            ['content-type: application/json', 'authorization: Bearer ' . otp_cfg('RESEND_API_KEY')],
            json_encode(['from' => "{$fromName} <{$from}>", 'to' => [$to], 'subject' => $subject, 'html' => $html, 'text' => $text])
        );
        return [$c >= 200 && $c < 300, "resend HTTP $c " . substr($r, 0, 200)];
    }
    return [false, 'no email provider configured (set BREVO_API_KEY or RESEND_API_KEY)'];
}

function otp_send_whatsapp(string $phone, string $name, string $code, int $minutes = 5): array {
    $token = otp_cfg('FONNTE_TOKEN');
    if ($token === '') return [false, 'FONNTE_TOKEN not set'];
    $target = otp_phone_local($phone);
    if (strlen($target) < 9) return [false, 'invalid phone'];

    $msg = "*Libello Library*\n\nHalo {$name}, kode verifikasi reset password kamu:\n\n*{$code}*\n\n"
         . "Berlaku {$minutes} menit. Jangan bagikan kode ini ke siapa pun. Jika bukan kamu yang meminta, abaikan pesan ini.";

    [$c, $r] = otp_http_post(
        otp_cfg('OTP_FONNTE_URL', 'https://api.fonnte.com/send'),
        ['Authorization: ' . $token, 'content-type: application/x-www-form-urlencoded'],
        http_build_query(['target' => $target, 'message' => $msg, 'countryCode' => '62'])
    );
    $j  = json_decode($r, true);
    $ok = $c >= 200 && $c < 300 && is_array($j) && !empty($j['status']);
    return [$ok, "fonnte HTTP $c " . substr($r, 0, 200)];
}

/** Tabel pembatas permintaan OTP (anti spam ke email/WA korban & anti brute force). Dibuat otomatis. */
function otp_ensure_table(PDO $pdo): void {
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS `otp_requests` (
            `id` INT NOT NULL AUTO_INCREMENT,
            `user_id` INT DEFAULT NULL,
            `ip` VARCHAR(45) NOT NULL,
            `ok` TINYINT(1) NOT NULL DEFAULT 0,
            `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            KEY `idx_user` (`user_id`, `created_at`),
            KEY `idx_ip` (`ip`, `created_at`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    } catch (Throwable $e) {}
}
function otp_count(PDO $pdo, string $col, $val, int $minutes = 15): int {
    try {
        $st = $pdo->prepare("SELECT COUNT(*) FROM otp_requests WHERE $col = ? AND created_at > (NOW() - INTERVAL $minutes MINUTE)");
        $st->execute([$val]);
        return (int)$st->fetchColumn();
    } catch (Throwable $e) { return 0; }
}
function otp_log_request(PDO $pdo, ?int $userId, bool $ok): void {
    try {
        $pdo->prepare("INSERT INTO otp_requests (user_id, ip, ok) VALUES (?,?,?)")
            ->execute([$userId, substr((string)($_SERVER['REMOTE_ADDR'] ?? 'unknown'), 0, 45), $ok ? 1 : 0]);
        if (mt_rand(1, 30) === 1) $pdo->exec("DELETE FROM otp_requests WHERE created_at < (NOW() - INTERVAL 1 DAY)");
    } catch (Throwable $e) {}
}


/** Pembatas percobaan login (anti brute-force). Tabel dibuat otomatis. */
function login_throttle_table(PDO $pdo): void {
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS `login_attempts` (
            `id` INT NOT NULL AUTO_INCREMENT,
            `ident` VARCHAR(160) NOT NULL,
            `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            KEY `idx_ident` (`ident`, `created_at`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    } catch (Throwable $e) {}
}
function login_throttle_ident(string $username): string {
    return substr(strtolower(trim($username)) . '|' . (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown'), 0, 160);
}
function login_throttle_blocked(PDO $pdo, string $username, int $max = 7, int $minutes = 10): bool {
    login_throttle_table($pdo);
    try {
        $st = $pdo->prepare("SELECT COUNT(*) FROM login_attempts WHERE ident = ? AND created_at > (NOW() - INTERVAL $minutes MINUTE)");
        $st->execute([login_throttle_ident($username)]);
        return (int)$st->fetchColumn() >= $max;
    } catch (Throwable $e) { return false; }
}
function login_throttle_fail(PDO $pdo, string $username): void {
    login_throttle_table($pdo);
    try {
        $pdo->prepare("INSERT INTO login_attempts (ident) VALUES (?)")->execute([login_throttle_ident($username)]);
        if (mt_rand(1, 40) === 1) $pdo->exec("DELETE FROM login_attempts WHERE created_at < (NOW() - INTERVAL 1 DAY)");
    } catch (Throwable $e) {}
}
function login_throttle_clear(PDO $pdo, string $username): void {
    try { $pdo->prepare("DELETE FROM login_attempts WHERE ident = ?")->execute([login_throttle_ident($username)]); } catch (Throwable $e) {}
}

} // function_exists guard

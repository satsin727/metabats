<?php
/*
 * Application Email Automation (AEA) - library.
 * Independent from email_distribution*.php / email_lib.php.
 *
 * When an SM adds an application to a requirement, a draft is created:
 *   To   = consultant marketing email (consultants.cm_email)
 *   CC   = default CC group defined in Application Emails > Settings
 *   BCC  = email of the SM who added the application (users.email)
 * The draft is sent later through the Gmail API with OAuth tokens
 * (access token + refresh token) stored per user and Gmail address in `aea_tokens`.
 *
 * Tables: aea_settings, aea_tokens, aea_templates, aea_drafts, aea_attachments.
 */
if (defined('AEA_LIB_LOADED')) { return; }
define('AEA_LIB_LOADED', true);
require_once __DIR__ . '/config.php';

/* ---------------------------------------------------------------- database */

function aea_db(): PDO {
    static $db = null;
    if ($db === null) {
        $db = new PDO(DB_DSN, DB_USERNAME, DB_PASSWORD, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $db->exec('SET NAMES utf8mb4');
    }
    return $db;
}

function aea_h($v): string {
    return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function aea_now(): string { return gmdate('Y-m-d H:i:s'); }

function aea_local(?string $utc, string $fmt = 'm/d/Y g:i A'): string {
    if ($utc === null || $utc === '') return '';
    $t = strtotime($utc . ' UTC');
    return $t ? date($fmt, $t) : (string)$utc;
}

/* ------------------------------------------------------------------- login */

function aea_current_user(): array {
    if (empty($_SESSION['id']) || empty($_SESSION['username'])) {
        header('Location: admin.php');
        exit;
    }
    $q = aea_db()->prepare('SELECT uid, name, email, level, sess, status FROM users WHERE uid = ? LIMIT 1');
    $q->execute([(int)$_SESSION['id']]);
    $u = $q->fetch();
    if (!$u || (string)$u['sess'] !== (string)$_SESSION['username'] || (int)$u['status'] !== 1) {
        echo "<script>alert('Not Authorised to view this page, Not a valid session. Please Log-in again.');window.location.href='login.php';</script>";
        exit;
    }
    return $u;
}

function aea_csrf(): string {
    if (empty($_SESSION['aea_csrf'])) $_SESSION['aea_csrf'] = bin2hex(random_bytes(24));
    return $_SESSION['aea_csrf'];
}

function aea_verify_csrf(): void {
    if (!hash_equals(aea_csrf(), (string)($_POST['csrf'] ?? ''))) {
        throw new RuntimeException('Security token expired. Reload the page and try again.');
    }
}

function aea_redirect(string $page, string $notice = '', string $err = '', int $id = 0): void {
    $q = ['action' => 'appemail', 'page' => $page];
    if ($id > 0) $q['id'] = $id;
    if ($notice !== '') $q['notice'] = $notice;
    if ($err !== '') $q['err'] = $err;
    header('Location: admin.php?' . http_build_query($q));
    exit;
}

/* --------------------------------------------------------------- encryption */

function aea_key(): string {
    $key = getenv('EMAIL_SECRET_KEY');
    $bytes = $key ? base64_decode($key, true) : false;
    if ($bytes === false || strlen($bytes) !== 32) {
        throw new RuntimeException('EMAIL_SECRET_KEY must be a base64-encoded 32-byte key in config.php');
    }
    return $bytes;
}

function aea_encrypt(?string $value): ?string {
    if ($value === null || $value === '') return null;
    $iv = random_bytes(12);
    $tag = '';
    $cipher = openssl_encrypt($value, 'aes-256-gcm', aea_key(), OPENSSL_RAW_DATA, $iv, $tag);
    if ($cipher === false) throw new RuntimeException('Encryption failed');
    return base64_encode($iv . $tag . $cipher);
}

function aea_decrypt(?string $value): string {
    if ($value === null || $value === '') return '';
    $raw = base64_decode($value, true);
    if ($raw === false || strlen($raw) < 29) throw new RuntimeException('Invalid stored secret');
    $plain = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', aea_key(), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
    if ($plain === false) throw new RuntimeException('Could not decrypt stored secret');
    return $plain;
}

/* ------------------------------------------------------------------- schema */

function aea_schema(): void {
    static $done = false;
    if ($done) return;
    $done = true;
    $db = aea_db();
    $tables = [
        "CREATE TABLE IF NOT EXISTS aea_settings (
            id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
            cc_emails TEXT NULL,
            default_cc_group_id INT NOT NULL DEFAULT 0,
            default_template_id INT NOT NULL DEFAULT 0,
            google_client_id VARCHAR(255) NOT NULL DEFAULT '',
            google_client_secret_enc TEXT NULL,
            smtp_host VARCHAR(150) NOT NULL DEFAULT '',
            smtp_port INT NOT NULL DEFAULT 587,
            smtp_secure VARCHAR(10) NOT NULL DEFAULT 'tls',
            smtp_username VARCHAR(254) NOT NULL DEFAULT '',
            smtp_password_enc TEXT NULL,
            smtp_from_email VARCHAR(254) NOT NULL DEFAULT '',
            smtp_from_name VARCHAR(150) NOT NULL DEFAULT '',
            default_send_method VARCHAR(10) NOT NULL DEFAULT 'gmail',
            updated_by INT NULL,
            updated_at DATETIME NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS aea_tokens (
            id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            email VARCHAR(254) NOT NULL,
            access_token_enc TEXT NULL,
            refresh_token_enc TEXT NULL,
            expires_at DATETIME NULL,
            scope VARCHAR(500) NULL,
            active TINYINT(1) NOT NULL DEFAULT 1,
            created_at DATETIME NULL,
            updated_at DATETIME NULL,
            UNIQUE KEY uq_aea_user_email (user_id, email),
            KEY idx_aea_email (email)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS aea_cc_groups (
            id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(150) NOT NULL,
            emails TEXT NOT NULL,
            is_default TINYINT(1) NOT NULL DEFAULT 0,
            active TINYINT(1) NOT NULL DEFAULT 1,
            created_at DATETIME NULL,
            updated_at DATETIME NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS aea_templates (
            id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(150) NOT NULL,
            subject VARCHAR(255) NOT NULL,
            body MEDIUMTEXT NOT NULL,
            default_to VARCHAR(254) NOT NULL DEFAULT '',
            default_cc TEXT NULL,
            default_bcc TEXT NULL,
            is_default TINYINT(1) NOT NULL DEFAULT 0,
            active TINYINT(1) NOT NULL DEFAULT 1,
            created_at DATETIME NULL,
            updated_at DATETIME NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS aea_drafts (
            id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
            app_id INT NOT NULL DEFAULT 0,
            reqid BIGINT NOT NULL DEFAULT 0,
            consultant_id INT NOT NULL DEFAULT 0,
            sm_uid INT NOT NULL DEFAULT 0,
            created_by INT NOT NULL DEFAULT 0,
            from_email VARCHAR(254) NOT NULL DEFAULT '',
            to_email VARCHAR(254) NOT NULL DEFAULT '',
            cc_emails TEXT NULL,
            bcc_emails TEXT NULL,
            subject VARCHAR(255) NOT NULL DEFAULT '',
            body MEDIUMTEXT NULL,
            template_id INT NOT NULL DEFAULT 0,
            send_method VARCHAR(10) NOT NULL DEFAULT 'gmail',
            status VARCHAR(20) NOT NULL DEFAULT 'draft',
            sent_at DATETIME NULL,
            gmail_message_id VARCHAR(100) NULL,
            gmail_thread_id VARCHAR(100) NULL,
            last_error TEXT NULL,
            created_at DATETIME NULL,
            updated_at DATETIME NULL,
            KEY idx_aea_app (app_id),
            KEY idx_aea_status (status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS aea_attachments (
            id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
            draft_id INT NOT NULL,
            file_name VARCHAR(255) NOT NULL,
            stored_path VARCHAR(500) NOT NULL,
            mime_type VARCHAR(120) NOT NULL DEFAULT 'application/octet-stream',
            size_bytes BIGINT NOT NULL DEFAULT 0,
            source VARCHAR(20) NOT NULL DEFAULT 'upload',
            created_at DATETIME NULL,
            KEY idx_aea_draft (draft_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    ];
    foreach ($tables as $sql) {
        try { $db->exec($sql); }
        catch (Throwable $e) { error_log('aea_schema: ' . $e->getMessage()); }
    }
    $alters = [
        ['aea_settings', 'default_cc_group_id', 'ALTER TABLE aea_settings ADD COLUMN default_cc_group_id INT NOT NULL DEFAULT 0'],
        ['aea_settings', 'smtp_host', "ALTER TABLE aea_settings ADD COLUMN smtp_host VARCHAR(150) NOT NULL DEFAULT ''"],
        ['aea_settings', 'smtp_port', 'ALTER TABLE aea_settings ADD COLUMN smtp_port INT NOT NULL DEFAULT 587'],
        ['aea_settings', 'smtp_secure', "ALTER TABLE aea_settings ADD COLUMN smtp_secure VARCHAR(10) NOT NULL DEFAULT 'tls'"],
        ['aea_settings', 'smtp_username', "ALTER TABLE aea_settings ADD COLUMN smtp_username VARCHAR(254) NOT NULL DEFAULT ''"],
        ['aea_settings', 'smtp_password_enc', 'ALTER TABLE aea_settings ADD COLUMN smtp_password_enc TEXT NULL'],
        ['aea_settings', 'smtp_from_email', "ALTER TABLE aea_settings ADD COLUMN smtp_from_email VARCHAR(254) NOT NULL DEFAULT ''"],
        ['aea_settings', 'smtp_from_name', "ALTER TABLE aea_settings ADD COLUMN smtp_from_name VARCHAR(150) NOT NULL DEFAULT ''"],
        ['aea_settings', 'default_send_method', "ALTER TABLE aea_settings ADD COLUMN default_send_method VARCHAR(10) NOT NULL DEFAULT 'gmail'"],
        ['aea_drafts', 'send_method', "ALTER TABLE aea_drafts ADD COLUMN send_method VARCHAR(10) NOT NULL DEFAULT 'gmail'"],
        ['aea_templates', 'default_to', "ALTER TABLE aea_templates ADD COLUMN default_to VARCHAR(254) NOT NULL DEFAULT ''"],
        ['aea_templates', 'default_cc', 'ALTER TABLE aea_templates ADD COLUMN default_cc TEXT NULL'],
        ['aea_templates', 'default_bcc', 'ALTER TABLE aea_templates ADD COLUMN default_bcc TEXT NULL'],
        ['aea_attachments', 'data', 'ALTER TABLE aea_attachments ADD COLUMN data MEDIUMBLOB NULL'],
    ];
    foreach ($alters as $alt) {
        try {
            $chk = $db->prepare('SHOW COLUMNS FROM ' . $alt[0] . ' LIKE ?');
            $chk->execute([$alt[1]]);
            if (!$chk->fetch()) $db->exec($alt[2]);
        } catch (Throwable $e) {
            error_log('aea_schema col ' . $alt[1] . ': ' . $e->getMessage());
        }
    }
    try {
        if ((int)$db->query('SELECT COUNT(*) FROM aea_settings')->fetchColumn() === 0) {
            $db->exec("INSERT INTO aea_settings (id, cc_emails, default_template_id) VALUES (1, '', 0)");
        }
        if ((int)$db->query('SELECT COUNT(*) FROM aea_templates')->fetchColumn() === 0) {
            $subject = '{{job_title}} | {{location}} | {{job_type}}';
            $body = '<p>Hello,</p>'
                . '<p>Please share suitable consultants for the requirement below.</p>'
                . '<p><strong>Job Title:</strong> {{job_title}}<br />'
                . '<strong>Location:</strong> {{location}}<br />'
                . '<strong>Duration:</strong> {{duration}}<br />'
                . '<strong>Job Type:</strong> {{job_type}}</p>'
                . '{{end_client_line}}'
                . '{{job_description}}'
                . '<p>Thanks &amp; Regards,<br />{{sm_name}}<br />Metahorizon<br />{{sm_email}}</p>';
            $now = aea_now();
            $db->prepare('INSERT INTO aea_templates (name, subject, body, is_default, active, created_at, updated_at) VALUES (?,?,?,1,1,?,?)')
               ->execute(['C2C Requirement', $subject, $body, $now, $now]);
            $tid = (int)$db->lastInsertId();
            $db->prepare('UPDATE aea_settings SET default_template_id = ? WHERE id = 1 AND (default_template_id = 0 OR default_template_id IS NULL)')
               ->execute([$tid]);
        }
        if ((int)$db->query('SELECT COUNT(*) FROM aea_cc_groups')->fetchColumn() === 0) {
            $legacyCc = trim((string)$db->query('SELECT cc_emails FROM aea_settings WHERE id = 1')->fetchColumn());
            if ($legacyCc !== '') {
                $ccNow = aea_now();
                $db->prepare('INSERT INTO aea_cc_groups (name, emails, is_default, active, created_at, updated_at) VALUES (?,?,1,1,?,?)')
                   ->execute(['Default', $legacyCc, $ccNow, $ccNow]);
                $db->prepare('UPDATE aea_settings SET default_cc_group_id = ? WHERE id = 1')->execute([(int)$db->lastInsertId()]);
            }
        }
    } catch (Throwable $e) {
        error_log('aea_schema seed: ' . $e->getMessage());
    }
}

/* ----------------------------------------------------------------- settings */

function aea_settings(): array {
    $row = aea_db()->query('SELECT * FROM aea_settings WHERE id = 1')->fetch();
    if (!$row) {
        aea_db()->exec("INSERT INTO aea_settings (id, cc_emails, default_template_id) VALUES (1, '', 0)");
        $row = aea_db()->query('SELECT * FROM aea_settings WHERE id = 1')->fetch();
    }
    return $row ?: [];
}

function aea_default_template(int $preferredId = 0): ?array {
    $db = aea_db();
    if ($preferredId > 0) {
        $q = $db->prepare('SELECT * FROM aea_templates WHERE id = ? AND active = 1');
        $q->execute([$preferredId]);
        $row = $q->fetch();
        if ($row) return $row;
    }
    $row = $db->query('SELECT * FROM aea_templates WHERE active = 1 ORDER BY is_default DESC, id ASC LIMIT 1')->fetch();
    return $row ?: null;
}

/* --------------------------------------------------------------- CC groups */

function aea_cc_groups(bool $activeOnly = true): array {
    return aea_db()->query('SELECT * FROM aea_cc_groups' . ($activeOnly ? ' WHERE active = 1' : '') . ' ORDER BY is_default DESC, name ASC, id ASC')->fetchAll();
}

/** The CC group used for new drafts: the default active group, or the legacy settings text. */
function aea_default_cc_group(): ?array {
    $row = aea_db()->query('SELECT * FROM aea_cc_groups WHERE active = 1 ORDER BY is_default DESC, id ASC LIMIT 1')->fetch();
    if ($row) return $row;
    $settings = aea_settings();
    $legacy = trim((string)($settings['cc_emails'] ?? ''));
    if ($legacy !== '') return ['id' => 0, 'name' => 'Default', 'emails' => $legacy, 'is_default' => 1, 'active' => 1];
    return null;
}

/* ------------------------------------------------------------- email fields */

function aea_parse_emails($raw, string $label): string {
    $out = [];
    foreach (preg_split('/[,;\r\n]+/', (string)$raw) as $v) {
        $v = trim($v);
        if ($v === '') continue;
        if (!filter_var($v, FILTER_VALIDATE_EMAIL) || strlen($v) > 254) {
            throw new RuntimeException('Invalid email address in ' . $label . ': ' . $v);
        }
        $out[strtolower($v)] = $v;
    }
    return implode(', ', array_values($out));
}

/** Parse template default To/CC/BCC. Each item can be an email or a placeholder like {{sm_email}}. */
function aea_parse_template_emails($raw, string $label): string {
    $out = [];
    foreach (preg_split('/[;,\r\n]+/', (string)$raw) as $v) {
        $v = trim($v);
        if ($v === '') continue;
        if (preg_match('/^\{\{\s*[a-zA-Z_]+\s*\}\}$/', $v)) {
            $v = preg_replace('/\s+/', '', $v);
            $out[$v] = $v;
            continue;
        }
        if (!filter_var($v, FILTER_VALIDATE_EMAIL) || strlen($v) > 254) {
            throw new RuntimeException('Invalid email or placeholder in ' . $label . ': ' . $v . '. Use an email address or a placeholder such as {{sm_email}}.');
        }
        $out[strtolower($v)] = $v;
    }
    return implode(', ', array_values($out));
}

/* --------------------------------------------------------------- text utils */

function aea_clean_html(string $html): string {
    $html = preg_replace('~<\s*(script|style|iframe|object|embed|form|meta|link)\b[^>]*>.*?<\s*/\s*\1\s*>~is', '', $html);
    $html = preg_replace('~<\s*(script|style|iframe|object|embed|form|meta|link)\b[^>]*/?>~i', '', (string)$html);
    $html = preg_replace('/\son[a-z]+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', (string)$html);
    $html = preg_replace('/\s(href|src)\s*=\s*(["\'])\s*javascript:[^"\']*\2/i', '', (string)$html);
    return trim((string)$html);
}

/** Build the lookup map of field values already shown in the email header. */
function aea_norm_key(string $s): string {
    return strtolower(trim((string)preg_replace('/[^a-z0-9]+/i', ' ', $s)));
}

/** Remove emoji, pictographs, replacement characters and leading decorative marks from one line. */
function aea_remove_jd_symbols(string $s): string {
    $s = str_replace(["\xC2\xA0", "\xE2\x80\x8B", "\xE2\x80\x8C", "\xE2\x80\x8D", "\xEF\xBB\xBF"], ' ', $s);
    $s = (string)preg_replace('/[\x{1F000}-\x{1FAFF}\x{2190}-\x{21FF}\x{2300}-\x{23FF}\x{2460}-\x{24FF}\x{25A0}-\x{27BF}\x{2B00}-\x{2BFF}\x{FE00}-\x{FE0F}\x{200D}\x{20E3}\x{FFFD}\x{FFFC}\x{E000}-\x{F8FF}\x{00A9}\x{00AE}\x{2122}]/u', '', $s);
    $s = ltrim($s, " \t?\xBF!*#~>\xBB\xAB|");
    return (string)$s;
}

/** Clean a header value (title, location, duration, client) for the email. */
function aea_clean_text_value($v): string {
    $v = aea_remove_jd_symbols((string)$v);
    $v = (string)preg_replace('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', '', $v);
    $v = (string)preg_replace('/(?:\+?\d{1,3}[\s.\-]?)?(?:\(?\d{2,4}\)?[\s.\-]?)?\d{3}[\s.\-]\d{4}\b/', '', $v);
    $v = (string)preg_replace('/(?<!\d)\d{10,15}(?!\d)/', '', $v);
    $v = (string)preg_replace('/\s+/u', ' ', $v);
    return trim($v, " \t\n\r\0\x0B-\xE2\x80\x93\xE2\x80\x94:|,;/");
}

/** True when a line talks about pay rate, salary or money. */
function aea_is_rate_line(string $line): bool {
    if (preg_match('/\b(?:pay\s*rate|hourly\s*rate|daily\s*rate|monthly\s*rate|annual\s*rate|bill(?:ing)?\s*rate|target\s*rate|rates?|salary|salaries|compensation|remuneration|ctc)\b/i', $line)) return true;
    if (preg_match('/[$\x{20AC}\x{00A3}\x{20B9}]\s*\d/u', $line)) return true;
    if (preg_match('/\b(?:usd|eur|gbp|inr|cad|aud)\s*\d/i', $line)) return true;
    if (preg_match('/\b\d+(?:[.,]\d+)?\s*[kK]?\s*(?:\/|per\s*)\s*(?:hr|hour|hours|month|year|annum|yr)\b/i', $line)) return true;
    if (preg_match('/\b\d+\s*(?:[-\x{2013}]|to)\s*\d+\s*(?:\/?\s*(?:hr|hour|usd|dollars?|per\s*hour))\b/iu', $line)) return true;
    return false;
}

/** True when a line has an email address or phone number. */
function aea_is_contact_line(string $line): bool {
    if (preg_match('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', $line)) return true;
    if (preg_match('/(?:\+?\d{1,3}[\s.\-]?)?(?:\(?\d{2,4}\)?[\s.\-]?)?\d{3}[\s.\-]\d{4}\b/', $line)) return true;
    if (preg_match('/(?<!\d)\d{10,15}(?!\d)/', $line)) return true;
    if (preg_match('/\b(?:phone|mobile|whatsapp|contact|call|reach|text)\b\s*(?:number|no\.?|#|:)?\s*[-+]?\d/i', $line)) return true;
    return false;
}

/** True when a line is only contract duration or job type words, for example "12+ months contract" or "C2C". */
function aea_is_duration_line(string $line, string $norm): bool {
    if ($norm === '') return false;
    $allowed = ['contract','contracts','of','with','potential','to','convert','conversion','extension','extendable','possible','long','term','c2c','corp','w2','1099','full','part','time','hire','temp','temporary','ongoing','renewable','basis','only','duration','months','month','mos','mo','years','year','yrs','yr','weeks','week','plus','and','or','on','going','start','asap','immediate'];
    foreach (explode(' ', $norm) as $w) {
        if ($w === '') continue;
        if (preg_match('/^\d+$/', $w)) continue;
        if (!in_array($w, $allowed, true)) return false;
    }
    return (bool)preg_match('/(?:\b\d+\s*\+?\s*(?:months?|mos?|years?|yrs?|weeks?)\b|\b(?:long\s*term|contract|corp\s*to\s*corp|c2c|w2|1099|full\s*time|part\s*time|contract\s*to\s*hire)\b)/i', $line);
}

/** True when a line is only work mode or a remote/onsite location, for example "100% Remote" or "Day 1 Onsite". */
function aea_is_work_mode_line(string $line, string $norm): bool {
    if ($norm === '') return false;
    $allowed = ['remote','hybrid','onsite','site','on','work','from','home','office','wfh','in','day','fully','anywhere','telecommute','usa','us','united','states','canada','uk','india'];
    foreach (explode(' ', $norm) as $w) {
        if ($w === '') continue;
        if (preg_match('/^\d+$/', $w)) continue;
        if (!in_array($w, $allowed, true)) return false;
    }
    return (bool)preg_match('/\b(?:remote|hybrid|onsite|work\s*from\s*(?:home|office)|wfh|in[\s-]*office|day\s*1|telecommute)\b/i', $line);
}

/** True when a short line repeats the job title or a close role title. */
function aea_is_title_repeat(string $line, string $norm, string $titleNorm): bool {
    if ($titleNorm === '' || $norm === '') return false;
    if ($norm === $titleNorm) return true;
    $lineWords = explode(' ', $norm);
    $titleWords = explode(' ', $titleNorm);
    if (count($lineWords) > 12) return false;
    if (strpos($norm, $titleNorm) === 0) return count($lineWords) <= count($titleWords) + 6;
    $roleWords = ['developer','developers','engineer','engineers','architect','analyst','manager','consultant','lead','specialist','programmer','designer','administrator','admin','scientist','tester','qa','devops','director','coordinator','recruiter'];
    $hasRole = false;
    foreach ($lineWords as $w) { if (in_array($w, $roleWords, true)) { $hasRole = true; break; } }
    if (!$hasRole) return false;
    $shared = 0;
    $uniqLine = array_unique($lineWords);
    $uniqTitle = array_unique($titleWords);
    foreach ($uniqLine as $w) { if (strlen($w) > 1 && in_array($w, $uniqTitle, true)) $shared++; }
    $ratio = $shared / max(1, count($uniqLine));
    return $ratio >= 0.5 && count($lineWords) <= count($titleWords) + 4;
}

/** True when a short line repeats the location value. */
function aea_is_location_repeat(string $line, string $norm, string $locNorm): bool {
    if ($locNorm === '' || $norm === '') return false;
    if ($norm === $locNorm || strpos($norm, $locNorm . ' ') === 0) {
        $rest = trim(substr($norm, strlen($locNorm)));
        return $rest === '' || count(explode(' ', $rest)) <= 6;
    }
    if (strpos($norm, $locNorm) !== false && count(explode(' ', $norm)) <= count(explode(' ', $locNorm)) + 5) return true;
    return false;
}

/** True when a line must not stay in the job description. */
function aea_jd_line_is_noise(string $line, array $values, array $valueMap, string $titleNorm, string $locNorm): bool {
    $norm = aea_norm_key($line);
    if ($norm === '') return true;
    if (isset($valueMap[$norm])) return true;
    if (aea_is_rate_line($line)) return true;
    if (aea_is_contact_line($line)) return true;
    if (aea_is_duration_line($line, $norm)) return true;
    if (aea_is_work_mode_line($line, $norm)) return true;
    if (aea_is_title_repeat($line, $norm, $titleNorm)) return true;
    if (aea_is_location_repeat($line, $norm, $locNorm)) return true;
    foreach ($values as $v) {
        $vn = aea_norm_key(aea_clean_text_value((string)$v));
        if ($vn === '' || strlen($vn) < 3) continue;
        if ($vn === $norm) return true;
        if (strpos($norm, $vn) === 0 && count(explode(' ', $norm)) <= count(explode(' ', $vn)) + 2) return true;
    }
    return false;
}

function aea_meta_value_map(array $values): array {
    $map = [];
    foreach ($values as $v) {
        $k = aea_norm_key(aea_clean_text_value((string)$v));
        if (strlen($k) > 1) $map[$k] = true;
    }
    return $map;
}

/** True when a line is only one of the values already shown in the template header. */
function aea_line_is_meta_value(string $line, array $valueMap): bool {
    if (!$valueMap) return false;
    $norm = strtolower(trim((string)preg_replace('/[^a-z0-9]+/i', ' ', $line)));
    return $norm !== '' && isset($valueMap[$norm]);
}

/** Drop lines that repeat header fields or contain noise (rate, salary, contact, duration, symbols). */
function aea_strip_jd_meta(string $text, array $values = []): string {
    $label = '(?:job\s*title|position\s*title|position|role|title|job\s*location|work\s*location|location(?:\s*(?:type|details|\(s\)))?|onsite\s*location|city|worksite|work\s*mode|mode|experience(?:\s*level)?|total\s*experience|job\s*duration|duration|contract\s*(?:duration|length|term|period)|length\s*of\s*(?:contract|assignment|engagement)|engagement\s*(?:duration|term|length|assignment)|assignment\s*(?:duration|length|end\s*date|start\s*date|end|start)|project\s*duration|job\s*type|employment\s*type|engagement\s*type|position\s*type|contract\s*type|end\s*client|client(?:\s*name)?|company(?:\s*name)?|openings?|no\.?\s*of\s*(?:openings?|positions?)|number\s*of\s*(?:openings?|positions?)|positions?|vacanc(?:y|ies)|visa(?:\s*status)?|work\s*authorization|start\s*date|end\s*date|pay\s*rate|rate|salary|compensation|phone(?:\s*number)?|contact(?:\s*(?:number|email|person))?|email)';
    $values = array_values($values);
    $valueMap = aea_meta_value_map($values);
    $titleNorm = aea_norm_key(aea_clean_text_value((string)($values[0] ?? '')));
    $locNorm = aea_norm_key(aea_clean_text_value((string)($values[1] ?? '')));
    $out = [];
    $skipNext = false;
    foreach (preg_split('/\r\n|\r|\n/', $text) as $line) {
        $raw = aea_remove_jd_symbols(str_replace(["\xC2\xA0", "\xE2\x80\x8B"], ' ', (string)$line));
        $trim = trim((string)preg_replace('/[ \t]+/u', ' ', $raw));
        if ($skipNext) {
            if ($trim === '') continue;
            $skipNext = false;
            continue;
        }
        if ($trim === '') { $out[] = ''; continue; }
        if (preg_match('/^' . $label . '\s*[:：\-–—]\s*$/iu', $trim)) { $skipNext = true; continue; }
        if (preg_match('/^' . $label . '\s*[:：\-–—]/iu', $trim)) continue;
        if (preg_match('/^(?:job\s*)?description\s*[:：\-–—]?\s*$/iu', $trim)) continue;
        if (preg_match('/^(?:job\s*)?description\s*[:：\-–—]\s*(.+)$/iu', $trim, $m)) $trim = trim($m[1]);
        if ($trim === '') continue;
        if (preg_match('/^[\-–—_=*]{3,}$/u', $trim)) continue;
        if (aea_jd_line_is_noise($trim, $values, $valueMap, $titleNorm, $locNorm)) continue;
        $out[] = $trim;
    }
    $text = (string)preg_replace("/\n{3,}/", "\n\n", implode("\n", $out));
    return trim($text);
}

/** Clean an HTML description through the same line cleaner (kept for compatibility). */
function aea_strip_jd_meta_html(string $html, array $values = []): string {
    $text = aea_strip_jd_meta(aea_html_to_text($html), $values);
    if ($text === '') return '';
    $out = '';
    foreach (explode("\n", $text) as $line) {
        $line = trim($line);
        if ($line === '') continue;
        $out .= '<p>' . aea_h($line) . '</p>';
    }
    return $out;
}

/** Format a job description as clean, readable HTML for the email body. */
function aea_job_description_html(string $raw, array $values = []): string {
    $raw = aea_clean_html($raw);
    if ($raw === '') return '';
    $text = aea_html_to_text($raw);
    $text = str_replace(["\xC2\xA0", "\xE2\x80\x8B"], ' ', $text);
    $text = aea_strip_jd_meta($text, $values);
    if ($text === '') return '';
    $wrapStart = '<div style="font-family:Arial,Helvetica,sans-serif;font-size:10pt;line-height:1.5;color:#000000;">';
    $html = '';
    $inList = false;
    $closeList = static function () use (&$html, &$inList) {
        if ($inList) { $html .= '</ul>'; $inList = false; }
    };
    foreach (explode("\n", $text) as $line) {
        $line = trim((string)preg_replace('/[ \t]+/u', ' ', $line));
        if ($line === '') { $closeList(); continue; }
        if (preg_match('/^(?:[-*\x{2022}\x{25CF}\x{25AA}\x{25E6}\x{2013}\x{2014}])\s+(.+)$/u', $line, $m)) {
            if (!$inList) { $html .= '<ul style="margin:0 0 6px 0;padding-left:20px;">'; $inList = true; }
            $html .= '<li style="margin:0 0 2px 0;">' . aea_h($m[1]) . '</li>';
            continue;
        }
        $closeList();
        if (preg_match('/^([A-Za-z][A-Za-z &\/()\-]{2,48}):$/', $line, $m)) {
            $html .= '<p style="margin:8px 0 4px 0;"><strong>' . aea_h($m[1]) . ':</strong></p>';
            continue;
        }
        // Each description line is its own paragraph, so no lines run together.
        $html .= '<p style="margin:0 0 6px 0;">' . aea_h($line) . '</p>';
    }
    $closeList();
    return $html === '' ? '' : $wrapStart . $html . '</div>';
}

/** Keep one font and one size in the whole email (Arial 10) and remove extra spacing. */
function aea_normalize_email_html(string $html): string {
    $html = aea_clean_html($html);
    // Remove font family, size, line height and colour from inline styles.
    $html = (string)preg_replace_callback('~style\s*=\s*"([^"]*)"~i', static function ($m) {
        $css = (string)preg_replace('/(?<![a-z-])(?:font-size|font-family|line-height|font|color)\s*:[^;]*;?/i', '', $m[1]);
        $css = trim((string)preg_replace('/\s+/', ' ', $css), " ;");
        return $css === '' ? '' : 'style="' . $css . '"';
    }, $html);
    // Headings keep bold, but use the same font size as the text.
    $html = (string)preg_replace('~<h([1-6])\b[^>]*>(.*?)</h\1>~is', '<p style="margin:0 0 6px 0;"><strong>$2</strong></p>', $html);
    $html = (string)preg_replace('~</?(?:font|small|big)\b[^>]*>~i', '', $html);
    $html = str_replace(["&nbsp;", "\xC2\xA0"], ' ', $html);
    // Collapse repeated spaces in text only, not inside tags.
    $parts = preg_split('/(<[^>]*>)/', $html, -1, PREG_SPLIT_DELIM_CAPTURE);
    if (is_array($parts)) {
        foreach ($parts as $i => $p) {
            if ($i % 2 === 0) $parts[$i] = (string)preg_replace('/[ \t]{2,}/u', ' ', $p);
        }
        $html = implode('', $parts);
    }
    $html = (string)preg_replace('~<p\b[^>]*>\s*(?:<br\s*/?>\s*)*</p>~i', '', $html);
    $html = (string)preg_replace('~(?:\s*<br\s*/?>\s*){2,}~i', '<br />', $html);
    return trim($html);
}

function aea_html_to_text(string $html): string {
    $html = preg_replace('~<br\s*/?>~i', "\n", $html);
    $html = preg_replace('~</(?:p|div|li|tr|h[1-6])\s*>~i', "\n", (string)$html);
    $html = preg_replace('~</t[dh]\s*>~i', ' ', (string)$html);
    $html = preg_replace('~<li\b[^>]*>~i', '- ', (string)$html);
    $text = strip_tags((string)$html);
    $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $text = str_replace("\xC2\xA0", ' ', $text);
    $text = str_replace(["\r\n", "\r"], "\n", $text);
    $lines = array_map(static function ($l) { return trim(preg_replace('/[ \t]+/u', ' ', $l)); }, explode("\n", $text));
    $text = preg_replace('/\n{3,}/', "\n\n", implode("\n", $lines));
    return trim((string)$text);
}

function aea_jobtype_label($jobtype): string {
    switch ((int)$jobtype) {
        case 1: return 'Contract';
        case 2: return 'Contract to Hire';
        case 3: return 'W2';
        case 4: return 'FTE';
        default: return '';
    }
}

/* ---------------------------------------------------- application + places */

function aea_draft_context(int $appId): ?array {
    $q = aea_db()->prepare("SELECT a.app_id, a.uid AS sm_uid, a.reqid, a.consultant_id, a.appdate,
            r.job_title, r.rlocation, r.rduration, r.jobtype, r.emp_type, r.rend_client, r.cid AS client_id,
            c.cfname, c.cmname, c.clname, c.cm_email, c.co_email, c.resume, c.skill,
            u.name AS sm_name, u.email AS sm_email,
            cl.companyname, cl.remail AS client_email,
            (SELECT j.rdesc FROM jd j WHERE j.reqid = a.reqid ORDER BY j.jd_id DESC LIMIT 1) AS rdesc,
            (SELECT sk.skillname FROM skill sk WHERE sk.sid = r.skillid LIMIT 1) AS skillname
        FROM app_data a
        JOIN req r ON r.reqid = a.reqid
        LEFT JOIN consultants c ON c.cid = a.consultant_id
        LEFT JOIN users u ON u.uid = a.uid
        LEFT JOIN clients cl ON cl.cid = r.cid
        WHERE a.app_id = ? LIMIT 1");
    $q->execute([$appId]);
    $row = $q->fetch();
    return $row ?: null;
}

function aea_placeholders(array $ctx, bool $html): array {
    $e = static function ($v) use ($html): string {
        $v = (string)$v;
        return $html ? htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') : $v;
    };
    $name = trim(preg_replace('/\s+/', ' ', trim(($ctx['cfname'] ?? '') . ' ' . ($ctx['cmname'] ?? '') . ' ' . ($ctx['clname'] ?? ''))));
    // {{consultant_name}} shows the first name only, for example "John".
    $firstName = trim((string)($ctx['cfname'] ?? ''));
    if ($firstName === '') { $firstName = (string)(explode(' ', $name)[0] ?? ''); }
    $jobType = aea_jobtype_label($ctx['jobtype'] ?? 0);
    if ($jobType === '') $jobType = (string)($ctx['emp_type'] ?? '');
    // Header values must not contain email addresses, phone numbers or symbol characters.
    $title = aea_clean_text_value($ctx['job_title'] ?? '');
    $location = aea_clean_text_value($ctx['rlocation'] ?? '');
    $duration = aea_clean_text_value($ctx['rduration'] ?? '');
    $endClient = aea_clean_text_value($ctx['rend_client'] ?? '');
    $company = aea_clean_text_value($ctx['companyname'] ?? '');
    if ($endClient === '') {
        $endLine = '';
    } else {
        $endLine = $html ? '<p><strong>End Client:</strong> ' . $e($endClient) . '</p>' : 'End Client: ' . $endClient;
    }
    $jdValues = [$title, $location, $duration, $jobType, $endClient, $company];
    $jdHtml = aea_job_description_html((string)($ctx['rdesc'] ?? ''), $jdValues);
    $jdValue = $html ? $jdHtml : aea_html_to_text($jdHtml);
    return [
        '{{req_id}}'           => $e((string)($ctx['reqid'] ?? '')),
        '{{job_title}}'        => $e($title),
        '{{location}}'         => $e($location),
        '{{duration}}'         => $e($duration),
        '{{job_type}}'         => $e($jobType),
        '{{emp_type}}'         => $e((string)($ctx['emp_type'] ?? '')),
        '{{job_description}}'  => $jdValue,
        '{{end_client}}'       => $e($endClient),
        '{{end_client_line}}'  => $endLine,
        '{{client}}'           => $e($company),
        '{{skill}}'            => $e((string)($ctx['skillname'] ?? '')),
        '{{consultant_name}}'  => $e($firstName),
        '{{consultant_email}}' => $e((string)($ctx['cm_email'] ?? '')),
        '{{sm_name}}'          => $e((string)($ctx['sm_name'] ?? '')),
        '{{sm_email}}'         => $e((string)($ctx['sm_email'] ?? '')),
        '{{date}}'             => $e(date('m/d/Y')),
    ];
}

/** Default To, CC and BCC saved on a template (empty when not set). Placeholders are filled from $ctx when given. */
function aea_template_defaults(array $tpl, ?array $ctx = null): array {
    $out = ['to' => '', 'cc' => '', 'bcc' => ''];
    $map = ['to' => 'default_to', 'cc' => 'default_cc', 'bcc' => 'default_bcc'];
    $ph = $ctx !== null ? aea_placeholders($ctx, false) : [];
    foreach ($map as $key => $col) {
        $raw = trim((string)($tpl[$col] ?? ''));
        if ($raw === '') continue;
        if ($ph) {
            $raw = trim(html_entity_decode(strtr($raw, $ph), ENT_QUOTES, 'UTF-8'));
            if ($raw === '') continue;
        }
        try {
            $v = aea_parse_emails($raw, 'template default ' . strtoupper($key));
        } catch (Throwable $e) {
            continue;
        }
        if ($key === 'to' && strpos($v, ',') !== false) continue;
        $out[$key] = $v;
    }
    return $out;
}

function aea_render_template(array $tpl, array $ctx): array {
    $subject = strtr((string)$tpl['subject'], aea_placeholders($ctx, false));
    $subject = trim(preg_replace('/\s+/', ' ', $subject));
    if (function_exists('mb_substr')) $subject = mb_substr($subject, 0, 255);
    else $subject = substr($subject, 0, 255);
    $body = strtr((string)$tpl['body'], aea_placeholders($ctx, true));
    // The editor may wrap the placeholder in a paragraph. Remove that wrapper so
    // the description block is valid HTML inside email clients.
    $body = (string)preg_replace('~<p\b[^>]*>(?:\s|&nbsp;)*(<div\b[^>]*>.*?</div>)(?:\s|&nbsp;)*</p>~is', '$1', $body);
    // Remove a lone "Job Description:" heading above the description.
    $body = (string)preg_replace('~<p\b[^>]*>\s*(?:<strong>|<b>)?\s*Job\s*Description\s*:?\s*(?:</strong>|</b>)?\s*</p>\s*~i', '', $body);
    $body = aea_normalize_email_html($body);
    $body = $body === '' ? '' : '<div style="font-family:Arial,Helvetica,sans-serif;font-size:10pt;line-height:1.5;color:#000000;">' . $body . '</div>';
    return [$subject, $body];
}

/* ------------------------------------------------------------------ OAuth */

function aea_redirect_uri(): string {
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    $host = (string)($_SERVER['HTTP_HOST'] ?? 'localhost');
    $dir = rtrim(str_replace('\\', '/', dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/'))), '/');
    return ($https ? 'https' : 'http') . '://' . $host . $dir . '/admin.php?action=appemail&page=oauth_callback';
}

function aea_oauth_configured(): bool {
    $s = aea_settings();
    return trim((string)($s['google_client_id'] ?? '')) !== '' && trim((string)($s['google_client_secret_enc'] ?? '')) !== '';
}

function aea_http(string $url, string $method = 'GET', array $headers = [], ?string $body = null): array {
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_TIMEOUT        => 45,
        ]);
        if ($body !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        $resp = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        if ($resp === false) throw new RuntimeException('Google request failed: ' . $err);
        return [$code, (string)$resp];
    }
    $opts = ['http' => ['method' => $method, 'header' => implode("\r\n", $headers), 'timeout' => 45, 'ignore_errors' => true]];
    if ($body !== null) $opts['http']['content'] = $body;
    $resp = @file_get_contents($url, false, stream_context_create($opts));
    $code = 0;
    if (!empty($http_response_header[0]) && preg_match('~HTTP/\S+\s+(\d{3})~', $http_response_header[0], $m)) $code = (int)$m[1];
    if ($resp === false) throw new RuntimeException('Google request failed (enable the PHP cURL extension)');
    return [$code, (string)$resp];
}

function aea_oauth_start(): void {
    $s = aea_settings();
    $clientId = trim((string)($s['google_client_id'] ?? ''));
    $clientSecret = aea_decrypt($s['google_client_secret_enc'] ?? null);
    if ($clientId === '' || $clientSecret === '') {
        throw new RuntimeException('Ask an administrator to save the Google OAuth Client ID and Client Secret in Settings first.');
    }
    $state = bin2hex(random_bytes(24));
    $_SESSION['aea_oauth_state'] = $state;
    $params = [
        'client_id'              => $clientId,
        'redirect_uri'           => aea_redirect_uri(),
        'response_type'          => 'code',
        'scope'                  => 'openid email https://www.googleapis.com/auth/gmail.send',
        'access_type'            => 'offline',
        'prompt'                 => 'consent',
        'include_granted_scopes' => 'true',
        'state'                  => $state,
    ];
    header('Location: https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query($params));
    exit;
}

function aea_oauth_callback(int $userId): string {
    if (!empty($_GET['error'])) {
        $err = preg_replace('/[^a-zA-Z0-9 _.-]/', '', (string)$_GET['error']);
        throw new RuntimeException('Google sign-in was cancelled or denied' . ($err !== '' ? ' (' . $err . ')' : '') . '.');
    }
    $state = (string)($_GET['state'] ?? '');
    $expected = (string)($_SESSION['aea_oauth_state'] ?? '');
    unset($_SESSION['aea_oauth_state']);
    if ($expected === '' || $state === '' || !hash_equals($expected, $state)) {
        throw new RuntimeException('OAuth session expired. Click Connect Gmail again.');
    }
    $code = trim((string)($_GET['code'] ?? ''));
    if ($code === '') throw new RuntimeException('Google did not return an authorization code.');
    $s = aea_settings();
    $clientId = trim((string)($s['google_client_id'] ?? ''));
    $clientSecret = aea_decrypt($s['google_client_secret_enc'] ?? null);
    if ($clientId === '' || $clientSecret === '') throw new RuntimeException('Google OAuth Client ID / Client Secret are not configured.');

    [$status, $resp] = aea_http('https://oauth2.googleapis.com/token', 'POST', ['Content-Type: application/x-www-form-urlencoded'], http_build_query([
        'code'          => $code,
        'client_id'     => $clientId,
        'client_secret' => $clientSecret,
        'redirect_uri'  => aea_redirect_uri(),
        'grant_type'    => 'authorization_code',
    ]));
    $data = json_decode((string)$resp, true);
    if ($status !== 200 || empty($data['access_token'])) {
        $msg = (string)($data['error_description'] ?? $data['error'] ?? ('HTTP ' . $status));
        throw new RuntimeException('Google token exchange failed: ' . $msg);
    }

    $email = '';
    if (!empty($data['id_token'])) {
        $parts = explode('.', (string)$data['id_token']);
        if (count($parts) >= 2) {
            $payload = json_decode((string)base64_decode(strtr($parts[1], '-_', '+/')), true);
            $email = trim((string)($payload['email'] ?? ''));
        }
    }
    if ($email === '') {
        [$st2, $r2] = aea_http('https://www.googleapis.com/oauth2/v3/userinfo', 'GET', ['Authorization: Bearer ' . $data['access_token']]);
        $u2 = json_decode((string)$r2, true);
        $email = trim((string)($u2['email'] ?? ''));
    }
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        throw new RuntimeException('Could not read the Gmail address from Google.');
    }

    $refresh = (string)($data['refresh_token'] ?? '');
    $expiresAt = gmdate('Y-m-d H:i:s', time() + max(60, (int)($data['expires_in'] ?? 3600)));
    $now = aea_now();
    $scope = substr((string)($data['scope'] ?? ''), 0, 500);
    $db = aea_db();
    $q = $db->prepare('SELECT id, refresh_token_enc FROM aea_tokens WHERE user_id = ? AND email = ? LIMIT 1');
    $q->execute([$userId, $email]);
    $existing = $q->fetch();
    if ($existing) {
        $encRefresh = $refresh !== '' ? aea_encrypt($refresh) : ($existing['refresh_token_enc'] ?: null);
        $db->prepare('UPDATE aea_tokens SET access_token_enc = ?, refresh_token_enc = ?, expires_at = ?, scope = ?, active = 1, updated_at = ? WHERE id = ?')
           ->execute([aea_encrypt((string)$data['access_token']), $encRefresh, $expiresAt, $scope, $now, (int)$existing['id']]);
    } else {
        $db->prepare('INSERT INTO aea_tokens (user_id, email, access_token_enc, refresh_token_enc, expires_at, scope, active, created_at, updated_at) VALUES (?,?,?,?,?,?,1,?,?)')
           ->execute([$userId, $email, aea_encrypt((string)$data['access_token']), $refresh !== '' ? aea_encrypt($refresh) : null, $expiresAt, $scope, $now, $now]);
    }
    return $email;
}

function aea_token_row_by_email(string $email): ?array {
    $q = aea_db()->prepare('SELECT * FROM aea_tokens WHERE email = ? AND active = 1 ORDER BY updated_at DESC, id DESC LIMIT 1');
    $q->execute([$email]);
    return $q->fetch() ?: null;
}

function aea_token_access(array $token): string {
    $expires = !empty($token['expires_at']) ? (int)strtotime($token['expires_at'] . ' UTC') : 0;
    if ($expires > time() + 60) {
        try {
            $access = aea_decrypt($token['access_token_enc'] ?? null);
            if ($access !== '') return $access;
        } catch (Throwable $e) {
            // fall through to refresh
        }
    }
    $refresh = aea_decrypt($token['refresh_token_enc'] ?? null);
    if ($refresh === '') {
        throw new RuntimeException('No refresh token stored for ' . $token['email'] . '. Connect this Gmail account again in Settings.');
    }
    $settings = aea_settings();
    $clientId = trim((string)($settings['google_client_id'] ?? ''));
    $clientSecret = aea_decrypt($settings['google_client_secret_enc'] ?? null);
    if ($clientId === '' || $clientSecret === '') {
        throw new RuntimeException('Google OAuth Client ID / Client Secret are not configured in Settings.');
    }
    [$code, $resp] = aea_http('https://oauth2.googleapis.com/token', 'POST', ['Content-Type: application/x-www-form-urlencoded'], http_build_query([
        'client_id'     => $clientId,
        'client_secret' => $clientSecret,
        'refresh_token' => $refresh,
        'grant_type'    => 'refresh_token',
    ]));
    $data = json_decode((string)$resp, true);
    if ($code !== 200 || empty($data['access_token'])) {
        $msg = (string)($data['error_description'] ?? $data['error'] ?? ('HTTP ' . $code));
        if (($data['error'] ?? '') === 'invalid_grant') {
            aea_db()->prepare('UPDATE aea_tokens SET active = 0, updated_at = ? WHERE id = ?')->execute([aea_now(), (int)$token['id']]);
            throw new RuntimeException('Gmail connection for ' . $token['email'] . ' expired or was revoked. Connect it again in Settings.');
        }
        throw new RuntimeException('Could not refresh the Gmail token: ' . $msg);
    }
    $newAccess = (string)$data['access_token'];
    $newRefresh = !empty($data['refresh_token']) ? (string)$data['refresh_token'] : null;
    $expiresIn = max(60, (int)($data['expires_in'] ?? 3600));
    aea_db()->prepare('UPDATE aea_tokens SET access_token_enc = ?, refresh_token_enc = COALESCE(?, refresh_token_enc), expires_at = ?, updated_at = ? WHERE id = ?')
       ->execute([aea_encrypt($newAccess), $newRefresh !== null ? aea_encrypt($newRefresh) : null,
                  gmdate('Y-m-d H:i:s', time() + $expiresIn), aea_now(), (int)$token['id']]);
    return $newAccess;
}

/* ------------------------------------------------------------------ drafts */

function aea_draft(int $id): ?array {
    $q = aea_db()->prepare("SELECT d.*, r.job_title, r.rlocation, r.rduration, r.rend_client, r.jobtype, r.emp_type,
            c.cfname, c.cmname, c.clname, c.cm_email, c.resume AS consultant_resume,
            sm.name AS sm_name, sm.email AS sm_email, creator.name AS creator_name,
            cl.companyname, cl.remail AS client_email
        FROM aea_drafts d
        LEFT JOIN req r ON r.reqid = d.reqid
        LEFT JOIN consultants c ON c.cid = d.consultant_id
        LEFT JOIN users sm ON sm.uid = d.sm_uid
        LEFT JOIN users creator ON creator.uid = d.created_by
        LEFT JOIN clients cl ON cl.cid = r.cid
        WHERE d.id = ? LIMIT 1");
    $q->execute([$id]);
    return $q->fetch() ?: null;
}

/** Draft ids the current user may open, oldest first (used for Previous / Next). */
function aea_visible_draft_ids(array $user, bool $canSeeAll): array {
    if ($canSeeAll) {
        return array_map('intval', aea_db()->query('SELECT id FROM aea_drafts ORDER BY id ASC')->fetchAll(PDO::FETCH_COLUMN));
    }
    $q = aea_db()->prepare('SELECT id FROM aea_drafts WHERE created_by = ? OR sm_uid = ? ORDER BY id ASC');
    $q->execute([(int)$user['uid'], (int)$user['uid']]);
    return array_map('intval', $q->fetchAll(PDO::FETCH_COLUMN));
}

function aea_can_edit(array $user, array $draft): bool {
    return in_array((int)$user['level'], [1, 2], true)
        || (int)$draft['created_by'] === (int)$user['uid']
        || (int)$draft['sm_uid'] === (int)$user['uid'];
}

function aea_attachments(int $draftId): array {
    $q = aea_db()->prepare('SELECT id, draft_id, file_name, stored_path, mime_type, size_bytes, source, created_at FROM aea_attachments WHERE draft_id = ? ORDER BY id');
    $q->execute([$draftId]);
    return $q->fetchAll();
}

function aea_attachment(int $attId): ?array {
    $q = aea_db()->prepare('SELECT id, draft_id, file_name, stored_path, mime_type, size_bytes, source, created_at FROM aea_attachments WHERE id = ? LIMIT 1');
    $q->execute([$attId]);
    return $q->fetch() ?: null;
}

/**
 * Resume bytes for view, download and send. The file on disk is used first,
 * then the copy stored in the database. The database copy keeps the resume
 * available on any server that uses the same database.
 */
function aea_attachment_bytes(array $a): string {
    $rel = ltrim(str_replace('\\', '/', (string)($a['stored_path'] ?? '')), '/');
    if ($rel !== '' && strpos($rel, '..') === false) {
        $abs = __DIR__ . '/' . $rel;
        if (is_file($abs)) {
            $data = @file_get_contents($abs);
            if ($data !== false && $data !== '') {
                try {
                    $st = aea_db()->prepare('UPDATE aea_attachments SET data = ? WHERE id = ? AND data IS NULL');
                    $st->bindValue(1, $data, PDO::PARAM_LOB);
                    $st->bindValue(2, (int)$a['id'], PDO::PARAM_INT);
                    $st->execute();
                } catch (Throwable $e) { /* keep going */ }
                return $data;
            }
        }
    }
    $q = aea_db()->prepare('SELECT data FROM aea_attachments WHERE id = ? LIMIT 1');
    $q->execute([(int)$a['id']]);
    $blob = $q->fetchColumn();
    if ($blob !== false && $blob !== null && $blob !== '') return (string)$blob;
    throw new RuntimeException('Attachment file is missing: ' . (string)($a['file_name'] ?? ''));
}

function aea_mime_type(string $path, string $name): string {
    $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    $map = [
        'pdf'  => 'application/pdf',
        'doc'  => 'application/msword',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'rtf'  => 'application/rtf',
        'txt'  => 'text/plain',
        'odt'  => 'application/vnd.oasis.opendocument.text',
    ];
    if (function_exists('finfo_open') && is_file($path)) {
        $fi = finfo_open(FILEINFO_MIME_TYPE);
        $m = $fi ? finfo_file($fi, $path) : '';
        if ($fi) finfo_close($fi);
        if ($m) return $m;
    }
    return $map[$ext] ?? 'application/octet-stream';
}

/**
 * Create the draft when an application is added to a requirement.
 * Returns the new draft id. Safe to call from addapp.php.
 */
function aea_create_draft_for_app(int $appId, ?int $smUid = null): int {
    aea_schema();
    $db = aea_db();
    $ctx = aea_draft_context($appId);
    if (!$ctx) throw new RuntimeException('Application not found for email draft.');
    $smUid = ($smUid !== null && $smUid > 0) ? $smUid : (int)$ctx['sm_uid'];
    if ($smUid <= 0) $smUid = (int)($ctx['sm_uid'] ?? 0);

    $settings = aea_settings();
    $tpl = aea_default_template((int)($settings['default_template_id'] ?? 0));
    $tplDef = $tpl ? aea_template_defaults($tpl, $ctx) : ['to' => '', 'cc' => '', 'bcc' => ''];

    $to = trim((string)($ctx['cm_email'] ?? ''));
    if ($to === '0') $to = '';
    if ($to !== '' && !filter_var($to, FILTER_VALIDATE_EMAIL)) $to = '';
    if ($tplDef['to'] !== '') $to = $tplDef['to'];

    // BCC: the SM who added the application to the role, plus the template default BCC.
    $bcc = '';
    $smEmail = trim((string)($ctx['sm_email'] ?? ''));
    if ($smEmail !== '' && filter_var($smEmail, FILTER_VALIDATE_EMAIL)) $bcc = $smEmail;

    $cc = '';
    try {
        $ccGroup = aea_default_cc_group();
        if ($ccGroup) $cc = aea_parse_emails((string)($ccGroup['emails'] ?? ''), 'CC group');
    } catch (Throwable $e) { $cc = ''; }
    if ($tplDef['cc'] !== '') $cc = $tplDef['cc'];
    if ($tplDef['bcc'] !== '') {
        $bcc = $tplDef['bcc'];
        if ($smEmail !== '' && filter_var($smEmail, FILTER_VALIDATE_EMAIL)) {
            try { $bcc = aea_parse_emails($bcc . ', ' . $smEmail, 'BCC'); } catch (Throwable $e) { /* keep template BCC */ }
        }
    }

    if ($tpl) {
        [$subject, $body] = aea_render_template($tpl, $ctx);
    } else {
        $subject = 'Requirement: ' . trim((string)($ctx['job_title'] ?? ''));
        $body = '<p>' . aea_h($ctx['job_title'] ?? '') . '</p>';
    }

    // Send from the SM's connected Gmail first, else any connected mailbox.
    $from = '';
    if ($smUid > 0) {
        $q = $db->prepare('SELECT email FROM aea_tokens WHERE active = 1 AND user_id = ? ORDER BY updated_at DESC, id DESC LIMIT 1');
        $q->execute([$smUid]);
        $from = (string)($q->fetchColumn() ?: '');
    }
    if ($from === '') {
        $from = (string)($db->query('SELECT email FROM aea_tokens WHERE active = 1 ORDER BY updated_at DESC, id DESC LIMIT 1')->fetchColumn() ?: '');
    }

    $createdBy = !empty($_SESSION['id']) ? (int)$_SESSION['id'] : $smUid;
    $sendMethod = (($settings['default_send_method'] ?? 'gmail') === 'smtp') ? 'smtp' : 'gmail';
    // The SMTP From is the default From when SMTP is the send method or no Gmail From is available.
    if ($sendMethod === 'smtp' || ($from === '' && aea_smtp_configured())) {
        [$smtpDefaultFrom] = aea_smtp_sender();
        if ($smtpDefaultFrom !== '' && filter_var($smtpDefaultFrom, FILTER_VALIDATE_EMAIL)) {
            $from = $smtpDefaultFrom;
            $sendMethod = 'smtp';
        }
    }
    $now = aea_now();
    $db->prepare("INSERT INTO aea_drafts (app_id, reqid, consultant_id, sm_uid, created_by, from_email, to_email, cc_emails, bcc_emails, subject, body, template_id, send_method, status, created_at, updated_at)
        VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?, 'draft', ?, ?)")
       ->execute([
           $appId, (int)$ctx['reqid'], (int)$ctx['consultant_id'], $smUid, $createdBy,
           $from, $to, $cc, $bcc, $subject, $body, $tpl ? (int)$tpl['id'] : 0, $sendMethod, $now, $now,
       ]);
    return (int)$db->lastInsertId();
}

/* ------------------------------------------------------------- attachments */

function aea_handle_upload(int $draftId): void {
    if (empty($_FILES['resume_file']) || !is_array($_FILES['resume_file'])) return;
    $f = $_FILES['resume_file'];
    $err = (int)($f['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($err === UPLOAD_ERR_NO_FILE) return;
    if ($err !== UPLOAD_ERR_OK) throw new RuntimeException('Resume upload failed (upload error code ' . $err . ').');
    $size = (int)($f['size'] ?? 0);
    if ($size <= 0) throw new RuntimeException('The uploaded file is empty.');
    if ($size > 15 * 1024 * 1024) throw new RuntimeException('Resume file is too large (max 15 MB).');
    $orig = trim((string)($f['name'] ?? ''));
    $ext = strtolower(pathinfo($orig, PATHINFO_EXTENSION));
    if (!in_array($ext, ['pdf', 'doc', 'docx', 'rtf', 'txt', 'odt'], true)) {
        throw new RuntimeException('Only PDF, DOC, DOCX, RTF, TXT or ODT files can be attached.');
    }
    $dir = __DIR__ . '/app_email_uploads';
    if (!is_dir($dir)) @mkdir($dir, 0755, true);
    if (!is_file($dir . '/.htaccess')) {
        @file_put_contents($dir . '/.htaccess', "Options -Indexes\n<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n");
    }
    $stored = 'app_email_uploads/' . date('Ymd') . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
    if (!move_uploaded_file((string)$f['tmp_name'], __DIR__ . '/' . $stored)) {
        throw new RuntimeException('Could not save the uploaded resume. Check folder write permission.');
    }
    $safeName = preg_replace('/[^A-Za-z0-9 ._()-]/', '_', basename($orig));
    if ($safeName === '' || $safeName === null) $safeName = 'resume.' . $ext;
    $bytes = @file_get_contents((string)$f['tmp_name']);
    if ($bytes === false) $bytes = '';
    $st = aea_db()->prepare('INSERT INTO aea_attachments (draft_id, file_name, stored_path, mime_type, size_bytes, source, created_at, data) VALUES (?,?,?,?,?,?,?,?)');
    $st->bindValue(1, $draftId, PDO::PARAM_INT);
    $st->bindValue(2, $safeName);
    $st->bindValue(3, $stored);
    $st->bindValue(4, aea_mime_type(__DIR__ . '/' . $stored, $safeName));
    $st->bindValue(5, $size, PDO::PARAM_INT);
    $st->bindValue(6, 'upload');
    $st->bindValue(7, aea_now());
    $st->bindValue(8, $bytes, $bytes === '' ? PDO::PARAM_NULL : PDO::PARAM_LOB);
    $st->execute();
}

function aea_attach_consultant_resume(int $draftId, int $consultantId): void {
    $q = aea_db()->prepare('SELECT cfname, cmname, clname, resume FROM consultants WHERE cid = ?');
    $q->execute([$consultantId]);
    $c = $q->fetch();
    if (!$c) throw new RuntimeException('Consultant not found.');
    $resume = trim((string)($c['resume'] ?? ''));
    if ($resume === '' || $resume === '0') throw new RuntimeException('This consultant has no resume on file.');
    $resume = basename($resume);
    $rel = 'consultants_data/resume/' . $resume;
    $abs = __DIR__ . '/' . $rel;
    if (!is_file($abs)) throw new RuntimeException('The consultant resume file was not found on the server.');
    $dup = aea_db()->prepare('SELECT COUNT(*) FROM aea_attachments WHERE draft_id = ? AND stored_path = ?');
    $dup->execute([$draftId, $rel]);
    if ((int)$dup->fetchColumn() > 0) return;
    $ext = strtolower(pathinfo($resume, PATHINFO_EXTENSION));
    $name = trim(($c['cfname'] ?? '') . ' ' . ($c['clname'] ?? '')) . ' Resume' . ($ext ? '.' . $ext : '');
    $name = preg_replace('/[^A-Za-z0-9 ._()-]/', '_', $name);
    $bytes = @file_get_contents($abs);
    if ($bytes === false) $bytes = '';
    $st = aea_db()->prepare('INSERT INTO aea_attachments (draft_id, file_name, stored_path, mime_type, size_bytes, source, created_at, data) VALUES (?,?,?,?,?,?,?,?)');
    $st->bindValue(1, $draftId, PDO::PARAM_INT);
    $st->bindValue(2, $name);
    $st->bindValue(3, $rel);
    $st->bindValue(4, aea_mime_type($abs, $name));
    $st->bindValue(5, (int)filesize($abs), PDO::PARAM_INT);
    $st->bindValue(6, 'consultant');
    $st->bindValue(7, aea_now());
    $st->bindValue(8, $bytes, $bytes === '' ? PDO::PARAM_NULL : PDO::PARAM_LOB);
    $st->execute();
}

function aea_delete_attachment(int $draftId, int $attId): void {
    $q = aea_db()->prepare('SELECT * FROM aea_attachments WHERE id = ? AND draft_id = ?');
    $q->execute([$attId, $draftId]);
    $a = $q->fetch();
    if (!$a) return;
    aea_db()->prepare('DELETE FROM aea_attachments WHERE id = ?')->execute([$attId]);
    if (strpos((string)$a['stored_path'], 'app_email_uploads/') === 0) {
        $p = __DIR__ . '/' . $a['stored_path'];
        if (is_file($p)) @unlink($p);
    }
}

/* -------------------------------------------------------------- MIME + send */

function aea_header_value(string $value): string {
    $value = str_replace(["\r", "\n"], ' ', $value);
    if (preg_match('/^[\x20-\x7E]*$/', $value)) return $value;
    return '=?UTF-8?B?' . base64_encode($value) . '?=';
}

function aea_b64url(string $s): string {
    return rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
}

function aea_build_raw(array $draft, array $attachments, string $fromName = ''): string {
    $eol = "\r\n";
    $fromEmail = trim((string)($draft['from_email'] ?? ''));
    if ($fromEmail === '' || !filter_var($fromEmail, FILTER_VALIDATE_EMAIL)) {
        throw new RuntimeException('Choose a From Gmail address before sending.');
    }
    $to = aea_parse_emails((string)($draft['to_email'] ?? ''), 'To');
    if ($to === '') throw new RuntimeException('Add a To email address before sending.');
    $cc = aea_parse_emails((string)($draft['cc_emails'] ?? ''), 'CC');
    $bcc = aea_parse_emails((string)($draft['bcc_emails'] ?? ''), 'BCC');
    $subject = trim((string)($draft['subject'] ?? ''));
    if ($subject === '') throw new RuntimeException('Subject is required before sending.');
    $html = aea_clean_html((string)($draft['body'] ?? ''));
    $text = aea_html_to_text($html);
    if ($text === '') throw new RuntimeException('Email body is empty.');

    $domain = substr(strrchr($fromEmail, '@'), 1) ?: 'localhost';
    $headers = [];
    $headers[] = 'From: ' . ($fromName !== '' ? aea_header_value($fromName) . ' ' : '') . '<' . $fromEmail . '>';
    $headers[] = 'To: ' . $to;
    if ($cc !== '') $headers[] = 'Cc: ' . $cc;
    if ($bcc !== '') $headers[] = 'Bcc: ' . $bcc;
    $headers[] = 'Subject: ' . aea_header_value($subject);
    $headers[] = 'Date: ' . date('r');
    $headers[] = 'Message-ID: <' . bin2hex(random_bytes(12)) . '@' . $domain . '>';
    $headers[] = 'MIME-Version: 1.0';

    $alt = 'aea-alt-' . bin2hex(random_bytes(8));
    $mix = 'aea-mix-' . bin2hex(random_bytes(8));
    $hasAtt = !empty($attachments);
    $headers[] = $hasAtt
        ? 'Content-Type: multipart/mixed; boundary="' . $mix . '"'
        : 'Content-Type: multipart/alternative; boundary="' . $alt . '"';

    $body = '';
    if ($hasAtt) {
        $body .= '--' . $mix . $eol . 'Content-Type: multipart/alternative; boundary="' . $alt . '"' . $eol . $eol;
    }
    $body .= '--' . $alt . $eol
        . 'Content-Type: text/plain; charset=UTF-8' . $eol
        . 'Content-Transfer-Encoding: base64' . $eol . $eol
        . rtrim(chunk_split(base64_encode($text), 76, $eol)) . $eol;
    $body .= '--' . $alt . $eol
        . 'Content-Type: text/html; charset=UTF-8' . $eol
        . 'Content-Transfer-Encoding: base64' . $eol . $eol
        . rtrim(chunk_split(base64_encode($html), 76, $eol)) . $eol;
    $body .= '--' . $alt . '--' . $eol;

    if ($hasAtt) {
        foreach ($attachments as $a) {
            $rel = ltrim(str_replace('\\', '/', (string)$a['stored_path']), '/');
            $data = aea_attachment_bytes($a);
            $safeName = preg_replace('/[^A-Za-z0-9 ._()-]/', '_', (string)$a['file_name']);
            if ($safeName === '' || $safeName === null) $safeName = 'attachment.bin';
            $mime = preg_replace('~[^A-Za-z0-9/+.-]~', '', (string)($a['mime_type'] ?: 'application/octet-stream'));
            $body .= '--' . $mix . $eol
                . 'Content-Type: ' . $mime . '; name="' . $safeName . '"' . $eol
                . 'Content-Transfer-Encoding: base64' . $eol
                . 'Content-Disposition: attachment; filename="' . $safeName . '"' . $eol . $eol
                . rtrim(chunk_split(base64_encode($data), 76, $eol)) . $eol;
        }
        $body .= '--' . $mix . '--' . $eol;
    }
    return implode($eol, $headers) . $eol . $eol . $body;
}

function aea_smtp_sender(): array {
    $s = aea_settings();
    $from = trim((string)($s['smtp_from_email'] ?? ''));
    if ($from === '') $from = trim((string)($s['smtp_username'] ?? ''));
    return [$from, trim((string)($s['smtp_from_name'] ?? ''))];
}

function aea_smtp_configured(): bool {
    $s = aea_settings();
    [$from] = aea_smtp_sender();
    return trim((string)($s['smtp_host'] ?? '')) !== ''
        && filter_var($from, FILTER_VALIDATE_EMAIL)
        && trim((string)($s['smtp_password_enc'] ?? '')) !== '';
}

/** Pick the send method for a draft: SMTP when selected, or when the Gmail From is not connected and SMTP is ready. */
function aea_resolve_send_method(array $draft): string {
    if (($draft['send_method'] ?? 'gmail') === 'smtp') return 'smtp';
    $from = trim((string)($draft['from_email'] ?? ''));
    if ($from !== '' && aea_token_row_by_email($from)) return 'gmail';
    if (aea_smtp_configured()) return 'smtp';
    return 'gmail';
}

/** Send one draft through SMTP using the SMTP settings. Returns ['id' => ..., 'sent_at' => ...]. */
function aea_send_draft_smtp(int $draftId, bool $resend = false): array {
    $db = aea_db();
    $draft = aea_draft($draftId);
    if (!$draft) throw new RuntimeException('Draft not found.');
    if (!$resend && ($draft['status'] ?? '') === 'sent') throw new RuntimeException('This email was already sent.');
    $s = aea_settings();
    $host = trim((string)($s['smtp_host'] ?? ''));
    $port = (int)($s['smtp_port'] ?? 587);
    $secure = (string)($s['smtp_secure'] ?? 'tls');
    $username = trim((string)($s['smtp_username'] ?? ''));
    [$fromEmail, $fromName] = aea_smtp_sender();
    if ($host === '' || !filter_var($fromEmail, FILTER_VALIDATE_EMAIL)) {
        throw new RuntimeException('SMTP is not configured. Save the SMTP server and From email in Settings first.');
    }
    $password = aea_decrypt($s['smtp_password_enc'] ?? null);
    if ($password === '') {
        throw new RuntimeException('SMTP password is missing. Save the SMTP password in Settings first.');
    }
    $to = aea_parse_emails((string)($draft['to_email'] ?? ''), 'To');
    if ($to === '') throw new RuntimeException('Add a To email address before sending.');
    $cc = aea_parse_emails((string)($draft['cc_emails'] ?? ''), 'CC');
    $bcc = aea_parse_emails((string)($draft['bcc_emails'] ?? ''), 'BCC');
    $subject = trim((string)($draft['subject'] ?? ''));
    if ($subject === '') throw new RuntimeException('Subject is required before sending.');
    $html = aea_clean_html((string)($draft['body'] ?? ''));
    $plain = aea_html_to_text($html);
    if ($plain === '') throw new RuntimeException('Email body is empty.');

    require_once __DIR__ . '/vendor/autoload.php';
    $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
    try {
        $mail->isSMTP();
        $mail->Host = $host;
        $mail->Port = max(1, min(65535, $port));
        $mail->SMTPAuth = $username !== '';
        if ($username !== '') {
            $mail->Username = $username;
            $mail->Password = $password;
        }
        if ($secure === 'ssl') {
            $mail->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS;
            $mail->SMTPAutoTLS = false;
        } elseif ($secure === 'tls') {
            $mail->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
            $mail->SMTPAutoTLS = true;
        } else {
            $mail->SMTPSecure = '';
            $mail->SMTPAutoTLS = false;
        }
        $mail->Timeout = 25;
        $mail->CharSet = 'UTF-8';
        $displayName = $fromName !== '' ? $fromName : (string)($draft['sm_name'] ?? '');
        $mail->setFrom($fromEmail, $displayName);
        foreach (explode(',', $to) as $a) { $a = trim($a); if ($a !== '') $mail->addAddress($a); }
        foreach (explode(',', $cc) as $a) { $a = trim($a); if ($a !== '') $mail->addCC($a); }
        foreach (explode(',', $bcc) as $a) { $a = trim($a); if ($a !== '') $mail->addBCC($a); }
        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body = $html;
        $mail->AltBody = $plain;
        foreach (aea_attachments($draftId) as $a) {
            $rel = ltrim(str_replace('\\', '/', (string)$a['stored_path']), '/');
            $data = aea_attachment_bytes($a);
            $safeName = preg_replace('/[^A-Za-z0-9 ._()-]/', '_', (string)$a['file_name']);
            if ($safeName === '' || $safeName === null) $safeName = 'attachment.bin';
            $mime = preg_replace('~[^A-Za-z0-9/+.-]~', '', (string)($a['mime_type'] ?: 'application/octet-stream'));
            $mail->addStringAttachment($data, $safeName, 'base64', $mime);
        }
        $mail->send();
    } catch (Throwable $e) {
        $msg = substr($e->getMessage(), 0, 800);
        if ($resend) {
            $db->prepare('UPDATE aea_drafts SET last_error = ?, updated_at = ? WHERE id = ?')
               ->execute([$msg, aea_now(), $draftId]);
        } else {
            $db->prepare('UPDATE aea_drafts SET status = ?, last_error = ?, updated_at = ? WHERE id = ? AND status <> ?')
               ->execute(['failed', $msg, aea_now(), $draftId, 'sent']);
        }
        throw new RuntimeException('SMTP send failed: ' . $msg);
    }
    $now = aea_now();
    $msgId = substr((string)$mail->getLastMessageID(), 0, 100);
    if ($resend) {
        $db->prepare("UPDATE aea_drafts SET status = 'sent', sent_at = ?, gmail_message_id = ?, from_email = ?, send_method = 'smtp', last_error = NULL, updated_at = ? WHERE id = ?")
           ->execute([$now, $msgId, $fromEmail, $now, $draftId]);
    } else {
        $db->prepare("UPDATE aea_drafts SET status = 'sent', sent_at = ?, gmail_message_id = ?, from_email = ?, send_method = 'smtp', last_error = NULL, updated_at = ? WHERE id = ? AND status <> 'sent'")
           ->execute([$now, $msgId, $fromEmail, $now, $draftId]);
    }
    return ['id' => $msgId, 'sent_at' => $now];
}

/** Send one draft through the selected method (Gmail API or SMTP). */
function aea_send_draft(int $draftId, bool $resend = false): array {
    $db = aea_db();
    $draft = aea_draft($draftId);
    if (!$draft) throw new RuntimeException('Draft not found.');
    if (!$resend && ($draft['status'] ?? '') === 'sent') {
        throw new RuntimeException('This email was already sent.');
    }
    if (!aea_attachments($draftId)) {
        throw new RuntimeException('Upload a resume before sending this email.');
    }
    if (aea_resolve_send_method($draft) === 'smtp') {
        return aea_send_draft_smtp($draftId, $resend);
    }
    $fromEmail = trim((string)$draft['from_email']);
    $token = aea_token_row_by_email($fromEmail);
    if (!$token) {
        throw new RuntimeException('The From address ' . $fromEmail . ' is not connected to Gmail. Connect it in Settings or choose another From address.');
    }
    $access = aea_token_access($token);

    $attachments = aea_attachments($draftId);
    $ownerQ = $db->prepare('SELECT name FROM users WHERE uid = ?');
    $ownerQ->execute([(int)$token['user_id']]);
    $fromName = trim((string)($ownerQ->fetchColumn() ?: ''));
    $raw = aea_build_raw($draft, $attachments, $fromName);

    [$code, $resp] = aea_http(
        'https://gmail.googleapis.com/gmail/v1/users/me/messages/send',
        'POST',
        ['Authorization: Bearer ' . $access, 'Content-Type: application/json'],
        json_encode(['raw' => aea_b64url($raw)])
    );
    $data = json_decode((string)$resp, true);
    if ($code !== 200 || empty($data['id'])) {
        $msg = (string)($data['error']['message'] ?? $data['error_description'] ?? $data['error'] ?? ('HTTP ' . $code));
        if ($resend) {
            $db->prepare('UPDATE aea_drafts SET last_error = ?, updated_at = ? WHERE id = ?')
               ->execute([$msg, aea_now(), $draftId]);
        } else {
            $db->prepare('UPDATE aea_drafts SET status = ?, last_error = ?, updated_at = ? WHERE id = ? AND status <> ?')
               ->execute(['failed', $msg, aea_now(), $draftId, 'sent']);
        }
        throw new RuntimeException('Gmail send failed: ' . $msg);
    }
    $now = aea_now();
    if ($resend) {
        $db->prepare("UPDATE aea_drafts SET status = 'sent', sent_at = ?, gmail_message_id = ?, gmail_thread_id = ?, last_error = NULL, updated_at = ? WHERE id = ?")
           ->execute([$now, (string)$data['id'], (string)($data['threadId'] ?? ''), $now, $draftId]);
    } else {
        $db->prepare("UPDATE aea_drafts SET status = 'sent', sent_at = ?, gmail_message_id = ?, gmail_thread_id = ?, last_error = NULL, updated_at = ? WHERE id = ? AND status <> 'sent'")
           ->execute([$now, (string)$data['id'], (string)($data['threadId'] ?? ''), $now, $draftId]);
    }
    return ['id' => (string)$data['id'], 'sent_at' => $now];
}

/** Send a sent email again with the saved To, CC, BCC, subject, body and attachments. */
function aea_resend_draft(int $draftId): array {
    $draft = aea_draft($draftId);
    if (!$draft) throw new RuntimeException('Draft not found.');
    if (($draft['status'] ?? '') !== 'sent') throw new RuntimeException('Only sent emails can be resent.');
    if (!aea_attachments($draftId)) throw new RuntimeException('This email has no resume attachment, so it cannot be sent again.');
    return aea_send_draft($draftId, true);
}

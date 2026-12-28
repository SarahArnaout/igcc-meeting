<?php
declare(strict_types=1);

/** Hostinger-specific SMTP settings. Secrets are encrypted in the DB.
 * The AES key is generated locally and stored outside the public directory.
 */
final class SmtpSettings
{
    public const HOST = 'smtp.hostinger.com';
    public const DEFAULT_EMAIL = 'info@igcc.digital';
    public const DEFAULT_NAME = 'لجنة مكافحة الكسب غير المشروع';

    public function __construct(private PDO $db, private string $keyPath) {}

    private function query(string $sql, array $params = []): PDOStatement
    {
        $statement = $this->db->prepare($sql);
        $statement->execute($params);
        return $statement;
    }

    public static function validAddress(string $address): bool
    {
        return strlen($address) <= 254
            && !preg_match('/[\r\n\x00]/', $address)
            && filter_var($address, FILTER_VALIDATE_EMAIL) !== false;
    }

    private static function supportedPort(int $port): bool
    {
        return in_array($port, [465, 587], true);
    }

    private function readRow(bool $lock = false): ?array
    {
        $row = $this->query('SELECT * FROM meeting_smtp_settings WHERE id=1'.($lock?' FOR UPDATE':''))->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /** Mutating key operations are locked. File is never created during read or test. */
    private function key(bool $create): string
    {
        if (!function_exists('openssl_encrypt') || !function_exists('openssl_decrypt')) {
            throw new DomainException('امتداد OpenSSL غير متاح على السيرفر. يرجى تفعيله قبل إعداد البريد.');
        }
        if (is_link($this->keyPath)) {
            throw new DomainException('ملف مفتاح البريد غير صالح. يرجى مراجعة الإدارة التقنية.');
        }
        $oldUmask = umask(0077);
        try {
            $handle = @fopen($this->keyPath, $create ? 'c+b' : 'r+b');
        } finally {
            umask($oldUmask);
        }
        if (!$handle) {
            throw new DomainException($create
                ? 'تعذّر إنشاء مفتاح حماية البريد داخل المجلد الخاص config. تحقق من صلاحياته.'
                : 'مفتاح حماية البريد غير موجود أو غير قابل للقراءة. يرجى إعادة إدخال كلمة المرور.');
        }

        try {
            if (!flock($handle, $create ? LOCK_EX : LOCK_SH)) {
                throw new DomainException('تعذّر الوصول الآمن إلى مفتاح البريد.');
            }
            $stat = fstat($handle);
            if (!$stat || ($stat['mode'] & 0170000) !== 0100000) {
                throw new DomainException('ملف مفتاح البريد غير صالح.');
            }
            if (($stat['mode'] & 0077) !== 0) {
                if (!$create || !@chmod($this->keyPath,0600)) {
                    throw new DomainException('صلاحيات مفتاح البريد غير آمنة. يرجى ضبطه إلى 0600.');
                }
            }
            $key = stream_get_contents($handle, 33);
            if ($key === '') {
                if (!$create) throw new DomainException('مفتاح حماية البريد فارغ. يرجى إعادة إدخال كلمة المرور.');
                $key = random_bytes(32);
                if (!@chmod($this->keyPath, 0600) || fwrite($handle, $key) !== 32 || !fflush($handle)) {
                    // Avoid keeping a partially written key. Never replace a non-empty existing key.
                    ftruncate($handle, 0);
                    throw new DomainException('تعذّر حفظ مفتاح حماية البريد. تحقق من صلاحيات المجلد الخاص.');
                }
            }
            if (!is_string($key) || strlen($key) !== 32) {
                throw new DomainException('مفتاح حماية البريد غير صالح. يرجى التواصل مع الإدارة التقنية.');
            }
            return $key;
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    private function encrypt(string $password, string $address): string
    {
        $iv = random_bytes(12);
        $tag = '';
        $key = $this->key(true);
        $cipher = openssl_encrypt($password, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, 'meeting-smtp-v1|'.$address, 16);
        if ($cipher === false || strlen($tag) !== 16) {
            throw new DomainException('تعذّر حماية كلمة مرور البريد.');
        }
        return base64_encode($iv.$tag.$cipher);
    }

    private function decrypt(string $stored, string $address): string
    {
        $binary = base64_decode($stored, true);
        if ($binary === false || strlen($binary) < 29) {
            throw new DomainException('بيانات اعتماد البريد غير صالحة. يرجى إعادة إدخال كلمة المرور.');
        }
        $key = $this->key(false);
        $password = openssl_decrypt(substr($binary,28), 'aes-256-gcm', $key, OPENSSL_RAW_DATA,
            substr($binary,0,12), substr($binary,12,16), 'meeting-smtp-v1|'.$address);
        if (!is_string($password) || $password === '') {
            throw new DomainException('تعذّر فك حماية كلمة مرور البريد. يرجى إعادة إدخالها.');
        }
        return $password;
    }

    /** Only safe display metadata reaches templates; neither ciphertext nor password is returned. */
    public function display(): array
    {
        $row = $this->readRow();
        $result = [
            'sender_email' => self::DEFAULT_EMAIL,
            'sender_name' => self::DEFAULT_NAME,
            'smtp_port' => 465,
            'configured' => false,
            'has_password' => false,
            'last_test_at' => null,
            'last_test_state' => null,
            'last_test_error' => null
        ];
        if (!$row) {
            // Preserve a previously saved sender from v30 as a suggestion, not a configured account.
            $legacy = (string)($this->query("SELECT setting_value FROM meeting_settings WHERE setting_key='sender_email'")->fetchColumn() ?: '');
            if (self::validAddress($legacy)) $result['sender_email'] = $legacy;
            return $result;
        }
        foreach (['sender_email','sender_name','smtp_port','last_test_at','last_test_state','last_test_error'] as $name) {
            $result[$name] = $row[$name];
        }
        $result['smtp_port'] = (int)$result['smtp_port'];
        $result['has_password'] = $row['password_encrypted'] !== '';
        if ($result['has_password'] && self::validAddress($row['sender_email']) && self::supportedPort((int)$row['smtp_port'])) {
            try {
                // Check the key and authentication tag without exposing either secret to the UI.
                $this->decrypt($row['password_encrypted'], $row['sender_email']);
                $result['configured'] = true;
            } catch (DomainException $e) {
                $result['configured'] = false;
            }
        }
        return $result;
    }

    public function requireConfigured(): void
    {
        // Throws a predictable validation error before accepting a new approval.
        $this->credentials();
    }

    /** Used only as a transient input to the SMTP transport. Never pass to the view/log. */
    public function credentials(): array
    {
        $row = $this->readRow();
        if (!$row || !self::validAddress($row['sender_email']) || !self::supportedPort((int)$row['smtp_port']) || $row['password_encrypted']==='') {
            throw new DomainException('يرجى حفظ إعدادات SMTP وكلمة مرور البريد أولاً.');
        }
        return [
            'host' => self::HOST,
            'sender_email' => $row['sender_email'],
            'sender_name' => $row['sender_name'],
            'port' => (int)$row['smtp_port'],
            'password' => $this->decrypt($row['password_encrypted'], $row['sender_email']),
            'revision' => (string)$row['revision']
        ];
    }

    public function save(string $address, string $name, int $port, string $password): void
    {
        if (!self::validAddress($address)) throw new DomainException('يرجى إدخال عنوان البريد الكامل الصحيح.');
        if (!self::supportedPort($port)) throw new DomainException('اختر SSL على المنفذ 465 أو STARTTLS على المنفذ 587.');
        if (!preg_match('/^[^\p{C}]{1,150}$/uD', $name)) throw new DomainException('يرجى إدخال اسم مرسل صالح (من 1 إلى 150 حرفاً).');
        if (strlen($password)>512 || preg_match('/[\x00\r\n]/', $password)) throw new DomainException('كلمة مرور البريد غير صالحة أو تتجاوز الحد المسموح.');

        $this->db->beginTransaction();
        try {
            $old = $this->readRow(true);
            if ($password === '') {
                if (!$old || $old['sender_email'] !== $address || $old['password_encrypted'] === '') {
                    throw new DomainException('أدخل كلمة مرور صندوق البريد عند الإعداد لأول مرة أو عند تغيير البريد.');
                }
                $this->decrypt($old['password_encrypted'], $address);
                $encrypted = $old['password_encrypted'];
                if ((int)$old['smtp_port'] === $port && $old['sender_name'] === $name) {
                    $this->db->commit();
                    return; // identical settings retain the existing test result
                }
            } else {
                $encrypted = $this->encrypt($password, $address);
            }
            $this->query(
                "INSERT INTO meeting_smtp_settings(id,sender_email,sender_name,smtp_port,password_encrypted)
                 VALUES(1,?,?,?,?)
                 ON DUPLICATE KEY UPDATE sender_email=VALUES(sender_email),sender_name=VALUES(sender_name),
                   smtp_port=VALUES(smtp_port),password_encrypted=VALUES(password_encrypted),
                   revision=revision+1,last_test_at=NULL,last_test_token=NULL,last_test_state=NULL,last_test_error=NULL",
                [$address,$name,$port,$encrypted]
            );
            $this->db->commit();
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        }
    }

    /** One test per minute across administrators; only the same settings revision can receive its result. */
    public function startTest(string $revision): string
    {
        $token=bin2hex(random_bytes(16));
        $q = $this->query("UPDATE meeting_smtp_settings SET last_test_at=NOW(),last_test_token=?,last_test_state='pending',last_test_error=NULL
          WHERE id=1 AND revision=? AND (last_test_at IS NULL OR last_test_at<=DATE_SUB(NOW(),INTERVAL 60 SECOND))",[$token,$revision]);
        if ($q->rowCount()!==1) {
            throw new DomainException('يرجى الانتظار دقيقة بين محاولات الاختبار، أو إعادة فتح الصفحة إذا تغيرت الإعدادات.');
        }
        return $token;
    }

    public function finishTest(string $revision,string $token,bool $sent,string $error): bool
    {
        return $this->query("UPDATE meeting_smtp_settings SET last_test_state=?,last_test_error=? WHERE id=1 AND revision=? AND last_test_token=? AND last_test_state='pending'",
            [$sent?'sent':'failed',$sent?null:$error,$revision,$token])->rowCount()===1;
    }
}

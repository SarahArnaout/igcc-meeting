<?php
declare(strict_types=1);

use PHPMailer\PHPMailer\PHPMailer;
require_once __DIR__.'/SmtpSettings.php';
require_once ROOT.'/vendor/phpmailer/phpmailer/src/Exception.php';
require_once ROOT.'/vendor/phpmailer/phpmailer/src/SMTP.php';
require_once ROOT.'/vendor/phpmailer/phpmailer/src/PHPMailer.php';

/** Authentication, encryption and MIME assembly are provided by PHPMailer 7.5.0. */
final class ApprovalMail
{
    private SmtpSettings $settings;
    private string $failure = '';
    public function __construct(private PDO $db)
    {
        $this->settings = new SmtpSettings($db, ROOT.'/config/smtp-encryption.key');
    }

    private function query(string $sql, array $params = []): PDOStatement
    {
        $q=$this->db->prepare($sql);
        $q->execute($params);
        return $q;
    }

    public function displaySettings(): array {return $this->settings->display();}
    public function requireConfigured(): void {$this->settings->requireConfigured();}
    public function saveSettings(string $email,string $name,int $port,string $password): void
    {
        $this->settings->save($email,$name,$port,$password);
    }

    public static function failureText(?string $code): string
    {
        return match($code) {
            'authentication' => 'رفض خادم البريد المصادقة. تحقق من عنوان البريد وكلمة المرور.',
            'tls' => 'تعذر التحقق من الاتصال المشفّر. تحقق من شهادة السيرفر أو جرّب STARTTLS على 587.',
            'connection' => 'تعذر الاتصال بخادم SMTP. تحقق من فتح المنفذ 465 أو 587 على الاستضافة.',
            'recipient' => 'رفض خادم البريد عنوان المستلم. تحقق من صحته.',
            'sender' => 'رفض خادم البريد عنوان المرسل. تحقق من صلاحيات صندوق البريد.',
            'rate_limit' => 'رفض الخادم الطلب بسبب حد الإرسال أو التقييد المؤقت. أعد المحاولة لاحقاً.',
            'configuration' => 'إعدادات البريد غير مكتملة أو غير قابلة للقراءة.',
            default => 'تعذر إرسال البريد عبر SMTP. تحقق من إعدادات الاستضافة وحالة صندوق البريد.'
        };
    }

    private function classify(string $message): string
    {
        $m = strtolower($message);
        if (preg_match('/authenticat|535|5\.7\.8|5\.7\.9/', $m)) return 'authentication';
        if (preg_match('/certificate|ssl operation|tls|crypto|peer name|handshake/', $m)) return 'tls';
        if (preg_match('/rate limit|too many|quota|4\.7\.0|4\.7\.1/', $m)) return 'rate_limit';
        if (preg_match('/recipients? failed|recipient address rejected|rcpt to|invalid address/', $m)) return 'recipient';
        if (preg_match('/from address failed|sender address rejected|relay access denied|mail from/', $m)) return 'sender';
        if (preg_match('/connect|connection|timed out|timeout|network/', $m)) return 'connection';
        return 'transport';
    }

    public function lastFailureText(): string {return self::failureText($this->failure);}

    /** Builds a PHPMailer instance without touching the network. */
    private function buildMessage(array $config,string $recipient,string $subject,string $body): PHPMailer
    {
        if (!SmtpSettings::validAddress($recipient)) throw new DomainException('عنوان المستلم غير صالح.');
        if (!in_array($config['port'],[465,587],true)) throw new DomainException('منفذ SMTP غير صالح.');
        $mail = new PHPMailer(true);
        $mail->isSMTP();
        $mail->Host = SmtpSettings::HOST;
        $mail->Port = $config['port'];
        $mail->SMTPSecure = $config['port']===465 ? PHPMailer::ENCRYPTION_SMTPS : PHPMailer::ENCRYPTION_STARTTLS;
        $mail->SMTPAutoTLS = false; // encryption mode is explicitly selected; no plaintext fallback
        $mail->SMTPAuth = true;
        $mail->Username = $config['sender_email'];
        $mail->Password = $config['password'];
        $mail->SMTPDebug = 0;
        $mail->Timeout = 12;
        $mail->getSMTPInstance()->Timelimit = 20;
        $mail->SMTPKeepAlive = false;
        $mail->SMTPOptions = ['ssl'=>[
            'verify_peer'=>true,
            'verify_peer_name'=>true,
            'allow_self_signed'=>false,
            'peer_name'=>SmtpSettings::HOST
        ]];
        $mail->CharSet = PHPMailer::CHARSET_UTF8;
        $mail->Encoding = PHPMailer::ENCODING_BASE64;
        $mail->setFrom($config['sender_email'],$config['sender_name']);
        $mail->addReplyTo($config['sender_email'],$config['sender_name']);
        $mail->addAddress($recipient);
        $mail->isHTML(false);
        $mail->Subject = $subject;
        $mail->Body = $body;
        return $mail;
    }

    /** The result is SMTP acceptance, never a claim of Inbox delivery. */
    private function sendMessage(array $config,string $recipient,string $subject,string $body): bool
    {
        $this->failure='';
        if (!SmtpSettings::validAddress($recipient)) {$this->failure='recipient';return false;}
        $mail = null;
        try {
            $mail=$this->buildMessage($config,$recipient,$subject,$body);
            if ($mail->send()) return true;
            $this->failure=$this->classify((string)$mail->ErrorInfo);
            return false;
        } catch (Throwable $e) {
            // The raw SMTP error may contain addresses or transport data: classify, never log or render it.
            $this->failure=$e instanceof DomainException ? 'configuration' : $this->classify($e->getMessage().' '.($mail?$mail->ErrorInfo:''));
            return false;
        } finally {
            if ($mail) $mail->Password='';
        }
    }

    public function test(string $recipient): bool
    {
        if (!SmtpSettings::validAddress($recipient)) throw new DomainException('يرجى إدخال بريد تجريبي صالح تستطيع الوصول إليه.');
        $config=$this->settings->credentials();
        $testToken=$this->settings->startTest($config['revision']);
        $sent=$this->sendMessage($config,$recipient,'رسالة اختبار إعدادات SMTP',
            "هذه رسالة اختبار من نظام حجز الزيارات في لجنة مكافحة الكسب غير المشروع.\r\n"
            ."لا تتضمن طلب زيارة حقيقياً ولا تعني اعتماد أي موعد.\r\n"
            ."وقت الاختبار: ".date('Y-m-d H:i:s')." (توقيت دمشق).");
        if (!$this->settings->finishTest($config['revision'],$testToken,$sent,$this->failure)) {
            throw new DomainException('تغيرت إعدادات البريد أثناء الاختبار. اختبر الإعدادات الجديدة مجدداً.');
        }
        return $sent;
    }

    /** Hold the booking/notification row locks during a bounded SMTP attempt, avoiding concurrent duplicate sends.
     * If accepted but DB confirmation is lost, the SMTP/DB boundary cannot guarantee exactly-once delivery.
     */
    public static function approvalBody(array $slot): string {
        return "تم اعتماد طلب زيارتكم إلى لجنة مكافحة الكسب غير المشروع.\r\n\r\n"
                    ."تاريخ الزيارة: ".$slot['day']."\r\n"
                    ."الموعد: ".substr($slot['start'],0,5).' - '.substr($slot['end'],0,5)."\r\n\r\n"
                    ."يرجى الالتزام بالموعد المحدد، وفي حال التأخر عن الموعد يُعتبر الموعد ملغى.\r\n"
                    ."لجنة مكافحة الكسب غير المشروع";
    }
    public static function whatsappUrl(array $slot): string {
        if (($slot['status'] ?? '') !== 'approved') return '';
        $phone=meetingDigits(trim((string)($slot['phone'] ?? '')));
        if (preg_match('/^09[0-9]{8}$/D',$phone)) $phone='963'.substr($phone,1);
        elseif (preg_match('/^\+9639[0-9]{8}$/D',$phone)) $phone=substr($phone,1);
        elseif (preg_match('/^009639[0-9]{8}$/D',$phone)) $phone=substr($phone,2);
        if (!preg_match('/^9639[0-9]{8}$/D',$phone)) return '';
        return 'https://wa.me/'.$phone.'?text='.rawurlencode(self::approvalBody($slot));
    }
    public function send(int $id,string $version): bool
    {
        $this->failure='';
        $this->db->beginTransaction();
        try {
            $slot=$this->query("SELECT id,day,`start`,`end`,status,email,booking_version FROM slots WHERE id=? FOR UPDATE",[$id])->fetch(PDO::FETCH_ASSOC);
            if (!$slot || $slot['status']!=='approved' || (string)$slot['booking_version']!==$version) {
                throw new DomainException('لم يعد الطلب المعتمد صالحاً للإرسال. يرجى تحديث الصفحة.');
            }
            $notification=$this->query('SELECT state FROM approval_notifications WHERE slot_id=? AND booking_version=? FOR UPDATE',[$id,$version])->fetchColumn();
            if ($notification===false) throw new DomainException('لا يوجد إشعار اعتماد لهذا الطلب.');
            if ($notification==='sent') {$this->db->commit();return true;}
            $sent=false;
            try {
                $config=$this->settings->credentials();
                $body=self::approvalBody($slot);
                $sent=$this->sendMessage($config,(string)$slot['email'],'اعتماد موعد الزيارة',$body);
            } catch (DomainException $e) {
                $this->failure='configuration';
            }
            $this->query("UPDATE approval_notifications SET state=?,attempts=attempts+1,last_attempt=NOW(),sent_at=IF(?='sent',NOW(),NULL)
              WHERE slot_id=? AND booking_version=?",[$sent?'sent':'failed',$sent?'sent':'failed',$id,$version]);
            $this->db->commit();
            return $sent;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        }
    }
}

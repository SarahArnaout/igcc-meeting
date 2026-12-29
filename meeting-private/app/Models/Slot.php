<?php
final class Slot {
 public function __construct(private PDO $db) {}
 private function query($sql,$args=[]){$q=$this->db->prepare($sql);$q->execute($args);return $q;}
 public function days($admin){return $this->query('SELECT DISTINCT day FROM slots '.($admin?'':'WHERE day >= ?').' ORDER BY day',$admin?[]:[date('Y-m-d')])->fetchAll(PDO::FETCH_COLUMN);}
 public function dayCounts(bool $admin = false): array {
  $rows=$this->query("SELECT day,SUM(CASE WHEN status='available' AND TIMESTAMP(day,`start`)>? THEN 1 ELSE 0 END) AS free_count FROM slots WHERE day>=? AND day<? GROUP BY day ORDER BY day",[date('Y-m-d H:i:s'),date('Y-m-d'),self::weekLimit($admin)])->fetchAll(PDO::FETCH_ASSOC);
  $out=[];foreach($rows as $row) $out[$row['day']]=(int)$row['free_count'];return $out;
 }
 public static function weekLimit(bool $admin = false): string {
  $today = new DateTimeImmutable('today');
  return $today->modify('-'.$today->format('w').' days')->modify($admin ? '+14 days' : '+7 days')->format('Y-m-d');
 }
 public function savedDays(): array {
  return $this->query("SELECT DISTINCT day FROM slots WHERE day>=? AND day<? AND status='available' AND TIMESTAMP(day,`start`)>? ORDER BY day",[date('Y-m-d'),self::weekLimit(true),date('Y-m-d H:i:s')])->fetchAll(PDO::FETCH_COLUMN);
 }
 public function details(int $id) {return $this->query('SELECT id,day,`start`,`end`,status FROM slots WHERE id=?',[$id])->fetch(PDO::FETCH_ASSOC);}
 public function approvedContact(int $id,string $version): ?array {
  $row=$this->query("SELECT id,day,`start`,`end`,phone,status FROM slots WHERE id=? AND booking_version=? AND status='approved'",[$id,$version])->fetch(PDO::FETCH_ASSOC);
  return $row ?: null;
 }
 public function list($day){return $this->query('SELECT * FROM slots WHERE day=? ORDER BY `start`',[$day])->fetchAll(PDO::FETCH_ASSOC);}
 public function file($id,$archive=false){return $this->query('SELECT attachment FROM '.($archive?'visit_archive':'slots').' WHERE id=?',[$id])->fetchColumn();}
 public function scheduleDates(array $dates, string $start, string $end, int $duration, string $week): void {
 $this->db->beginTransaction();try {
 $this->query('SELECT id FROM schedule_mutex WHERE id=1 FOR UPDATE');
 $until=date('Y-m-d',strtotime($week.' +7 days'));
 // Replace only future, unbooked slots in the selected week. Booked rows remain intact.
 $this->query("DELETE FROM slots WHERE day>=? AND day<? AND status='available' AND TIMESTAMP(day,`start`)>?",[$week,$until,date('Y-m-d H:i:s')]);
 foreach ($dates as $day) {
 $this->query('INSERT INTO schedule_days(day) VALUES(?) ON DUPLICATE KEY UPDATE day=VALUES(day)',[$day]);
 $this->query('SELECT day FROM schedule_days WHERE day=? FOR UPDATE',[$day]);
 $first=strtotime($day.' '.$start); $last=strtotime($day.' '.$end); $length=$duration*60;
 for($t=$first;$t+$length<=$last;$t+=$length+900){
 if($t<=time())continue;
 $a=date('H:i:s',$t);$b=date('H:i:s',$t+$length);
 $low=date('H:i:s',max(strtotime($day.' 00:00:00'),$t-900));
 $high=date('H:i:s',min(strtotime($day.' 23:59:59'),$t+$length+900));
 if(!$this->query('SELECT COUNT(*) FROM slots WHERE day=? AND `start`<? AND `end`>?',[$day,$high,$low])->fetchColumn())
 $this->query('INSERT INTO slots(day,`start`,`end`) VALUES(?,?,?)',[$day,$a,$b]);
 }
 }
 $this->db->commit();}catch(Throwable $e){$this->db->rollBack();throw $e;}
 }
 public function book($id,$status,$name,$phone,$email,$reason,$file,$admin=false){return $this->query("UPDATE slots SET status=?,name=?,phone=?,email=?,reason=?,attachment=?, booking_version=booking_version+1 WHERE id=? AND status='available' AND TIMESTAMP(day,`start`)>? AND day<?",[$status,$name,$phone,$email,$reason,$file,$id,date('Y-m-d H:i:s'),self::weekLimit($admin)])->rowCount();}
 // The receipt and slot update commit together. A replay returns the original receipt,
 // including after the administrator has cancelled and reopened the slot.
 public function bookingReceipt(string $key): ?array {
  $row=$this->query('SELECT slot_id,day AS date,`start`,`end` FROM booking_request_receipts WHERE request_key=?',[$key])->fetch(PDO::FETCH_ASSOC);
  return $row ?: null;
 }
 public function bookOnce(string $key,array $appointment,string $status,string $name,string $phone,string $email,string $reason,?string $file): ?array {
  // Avoid the default long InnoDB lock wait on a public booking; never commit partially.
  $this->db->exec('SET SESSION innodb_lock_wait_timeout = 5');
  $this->db->beginTransaction();
  try {
   // Insert first: the primary key serializes retries even across database connections.
   try {
    $this->query('INSERT INTO booking_request_receipts(request_key,slot_id,day,`start`,`end`) VALUES(?,?,?,?,?)',[$key,$appointment['id'],$appointment['day'],$appointment['start'],$appointment['end']]);
   } catch (PDOException $e) {
    $this->db->rollBack();
    if ((string)$e->getCode()==='23000' && ($receipt=$this->bookingReceipt($key))) return ['receipt'=>$receipt,'created'=>false];
    throw $e;
   }
   if (!$this->book($appointment['id'],$status,$name,$phone,$email,$reason,$file,false)) {
    $this->db->rollBack();
    return null;
   }
   $receipt=['slot_id'=>$appointment['id'],'date'=>$appointment['day'],'start'=>$appointment['start'],'end'=>$appointment['end']];
   $this->db->commit();
   return ['receipt'=>$receipt,'created'=>true];
  } catch (Throwable $e) {
   if ($this->db->inTransaction()) $this->db->rollBack();
   throw $e;
  }
 }
 public function visits($from,$until){
 $sql="SELECT s.id,s.day,s.`start`,s.`end`,s.status,s.name,s.phone,s.email,s.reason,s.attachment,s.booking_version,0 AS archived,COALESCE(n.state,'none') AS mail_state,s.interview_notes,s.attendance FROM slots s LEFT JOIN approval_notifications n ON n.slot_id=s.id AND n.booking_version=s.booking_version WHERE s.status <> 'available' UNION ALL SELECT id,day,`start`,`end`,'rejected',name,phone,email,reason,attachment,0,1,'none',NULL,NULL FROM visit_archive";
 return $this->query('SELECT * FROM ('.$sql.') v '.($from?'WHERE day>=? AND day<? ':'').'ORDER BY day DESC, `start` DESC',$from?[$from,$until]:[])->fetchAll(PDO::FETCH_ASSOC);
 }
 public function saveInterview(int $id,string $version,string $notes,string $attendance): void {
 $this->db->beginTransaction();try {
 $row=$this->query("SELECT id FROM slots WHERE id=? AND booking_version=? AND status='approved' AND TIMESTAMP(day,`end`)<=? FOR UPDATE",[$id,$version,date('Y-m-d H:i:s')])->fetchColumn();
 if(!$row) throw new DomainException('لا يمكن تعديل ملاحظات هذا الموعد.');
 $this->query('UPDATE slots SET interview_notes=?,attendance=? WHERE id=?',[$notes,$attendance,$id]);
 $this->db->commit();}catch(Throwable $e){$this->db->rollBack();throw $e;}
 }
 public function decide($id,$decision,$version){
 $this->db->beginTransaction();try{
 $row=$this->query('SELECT * FROM slots WHERE id=? FOR UPDATE',[$id])->fetch(PDO::FETCH_ASSOC);
 if(!$row || (string)$row['booking_version']!==$version || !in_array($row['status'],['pending','approved'],true)) throw new DomainException('تم تغيير الطلب، يرجى تحديث الصفحة.');
 if($row['status']==='approved' && $row['day'].' '.$row['end']<=date('Y-m-d H:i:s')) throw new DomainException('الموعد المنتهي محفوظ في سجل المقابلات.');
 if($decision==='approved'){
 if($row['status']!=='pending') throw new DomainException('الطلب معتمد مسبقاً.');
 $this->query("UPDATE slots SET status='approved' WHERE id=?",[$id]);
 if (trim((string)$row['email']) !== '') $this->query("INSERT INTO approval_notifications(slot_id,booking_version,state) VALUES(?,?,'pending')",[$id,$version]);
 }else{
 $this->query('INSERT INTO visit_archive(slot_id,day,`start`,`end`,name,phone,email,reason,attachment) SELECT id,day,`start`,`end`,name,phone,email,reason,attachment FROM slots WHERE id=?',[$id]);
 $this->query("UPDATE slots SET status='available',name=NULL,phone=NULL,email=NULL,reason=NULL,attachment=NULL,booking_version=booking_version+1 WHERE id=?",[$id]);
 }
 $this->db->commit();return $decision==='approved' && trim((string)$row['email']) !== '';}catch(Throwable $e){$this->db->rollBack();throw $e;}
 }
}

<?php
/**
 * Lumos Follow-Up — SiteGround sender
 * -----------------------------------
 * Reads the CSV produced by the generator and sends each row as an email
 * through your SiteGround mailbox (SMTP), optionally saving a copy to the
 * Sent folder (IMAP) so it's recorded in webmail.
 *
 * Runs two ways:
 *   • Browser:  open this file, enter the password, upload the CSV.
 *   • CLI/cron: php send.php /path/to/Follow-up_FL2_Emails_With_HTML.csv
 *
 * Requires PHPMailer:  composer require phpmailer/phpmailer
 * (IMAP "save to Sent" needs the PHP imap extension — usually on at SiteGround.)
 */

/* ============================ CONFIG ============================ */
$CFG = [
  // Web form password (change it; required to send from the browser)
  'SECRET'        => 'change-this-password',

  // SiteGround SMTP — from Site Tools > Email > Accounts > ⋮ > Mail Configuration > Manual Settings
  'SMTP_HOST'     => 'mail.yourdomain.com',   // or secureXXX.sgcpanel.com
  'SMTP_PORT'     => 465,                      // 465 = SSL, 587 = STARTTLS
  'SMTP_SECURE'   => 'ssl',                    // 'ssl' for 465, 'tls' for 587
  'SMTP_USER'     => 'kaitlyn.kristy@yourdomain.com', // full mailbox address
  'SMTP_PASS'     => 'your-mailbox-password',

  // From / Reply-To  (FROM_EMAIL must equal SMTP_USER or SiteGround may reject it)
  'FROM_EMAIL'    => 'kaitlyn.kristy@yourdomain.com',
  'FROM_NAME'     => 'Kaitlyn Kristy',
  'REPLY_TO'      => '',                        // optional, e.g. same as FROM_EMAIL

  // Which flagged rows to send. Add 'CHECK' once you've reviewed them. Never 'HOLD'.
  'SEND_STATUSES' => ['READY'],

  // Throttle + safety (SiteGround: 400/hr StartUp & GrowBig, 800/hr GoGeek & Cloud)
  'DELAY_SECONDS' => 8,       // pause between sends (8s ≈ 450/hr pace)
  'HOURLY_CAP'    => 350,     // hard stop after this many in one run

  // Save a copy to the Sent folder so it shows in webmail ("registered in inbox")
  'SAVE_TO_SENT'  => true,
  'IMAP_HOST'     => 'mail.yourdomain.com',
  'IMAP_PORT'     => 993,
  'SENT_FOLDER'   => 'INBOX.Sent',             // some servers use 'Sent'

  // DRY RUN: true = don't actually send, just show what would happen. Flip to false to send.
  'TEST_MODE'     => true,

  // Optional compliance footer appended to every email (CAN-SPAM: postal address + opt-out)
  'FOOTER_HTML'   => '',   // e.g. '<p style="font:12px Arial;color:#888">Lumos Learning, PO Box …, City, ST · Reply STOP to opt out.</p>'
];
/* ======================== END CONFIG =========================== */

require __DIR__ . '/vendor/autoload.php';
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

$IS_CLI = (php_sapi_name() === 'cli');

/* ---------- CSV reader (handles quoted HTML with embedded newlines) ---------- */
function read_rows($path){
  $fh = fopen($path, 'r');
  if(!$fh) throw new Exception("Cannot open CSV: $path");
  $header = fgetcsv($fh);
  if(!$header) throw new Exception("Empty CSV");
  $idx = [];
  foreach($header as $i=>$h){ $idx[strtolower(trim($h))] = $i; }
  $col = function($names) use($idx){ foreach((array)$names as $n){ $k=strtolower(trim($n)); if(isset($idx[$k])) return $idx[$k]; } return -1; };
  $c = [
    'status'  => $col(['Status']),
    'first'   => $col(['FirstName','First Name']),
    'email'   => $col(['Email','Primary Email']),
    'subject' => $col(['Subject']),
    'html'    => $col(['Email HTML (paste into Brevo)','Email HTML','HTML']),
    'text'    => $col(['Email body (plain text)','Email body','Text']),
    'school'  => $col(['Landed School','School','Company']),
  ];
  foreach(['email','subject','html'] as $need){ if($c[$need]<0) throw new Exception("CSV is missing a required column ($need). Use the file the generator downloaded."); }
  $rows = [];
  while(($r = fgetcsv($fh)) !== false){
    if(count($r)===1 && trim($r[0])==='') continue;
    $g = function($k) use($r,$c){ return ($c[$k]>=0 && isset($r[$c[$k]])) ? $r[$c[$k]] : ''; };
    $rows[] = [
      'status'=>trim($g('status')), 'first'=>trim($g('first')), 'email'=>trim($g('email')),
      'subject'=>$g('subject'), 'html'=>$g('html'), 'text'=>$g('text'), 'school'=>trim($g('school')),
    ];
  }
  fclose($fh);
  return $rows;
}

/* ---------- build a configured PHPMailer ---------- */
function make_mailer($CFG){
  $m = new PHPMailer(true);
  $m->isSMTP();
  $m->Host       = $CFG['SMTP_HOST'];
  $m->SMTPAuth   = true;
  $m->Username   = $CFG['SMTP_USER'];
  $m->Password   = $CFG['SMTP_PASS'];
  $m->SMTPSecure = $CFG['SMTP_SECURE'];
  $m->Port       = (int)$CFG['SMTP_PORT'];
  $m->CharSet    = 'UTF-8';
  $m->setFrom($CFG['FROM_EMAIL'], $CFG['FROM_NAME']);
  if(!empty($CFG['REPLY_TO'])) $m->addReplyTo($CFG['REPLY_TO']);
  return $m;
}

/* ---------- save a copy to the Sent folder over IMAP ---------- */
function save_to_sent($CFG, $mimeString){
  if(empty($CFG['SAVE_TO_SENT']) || !function_exists('imap_open')) return 'skipped';
  $mbox = sprintf('{%s:%d/imap/ssl}%s', $CFG['IMAP_HOST'], (int)$CFG['IMAP_PORT'], $CFG['SENT_FOLDER']);
  $imap = @imap_open($mbox, $CFG['SMTP_USER'], $CFG['SMTP_PASS'], OP_HALFOPEN);
  if(!$imap) return 'imap-failed';
  $ok = @imap_append($imap, $mbox, $mimeString, "\\Seen");
  @imap_close($imap);
  return $ok ? 'saved' : 'append-failed';
}

/* ---------- main send ---------- */
function run_send($CFG, $path, $log){
  $rows = read_rows($path);
  $sendSet = array_map('strtoupper', $CFG['SEND_STATUSES']);
  $sent=0; $results=[];
  foreach($rows as $r){
    $status = strtoupper($r['status'] ?: 'READY');
    $to = $r['email'];
    $reason = '';
    if($status==='HOLD')                 $reason='skipped (HOLD — fix name first)';
    elseif(!in_array($status,$sendSet))  $reason="skipped (status $status not in send list)";
    elseif(!filter_var($to, FILTER_VALIDATE_EMAIL)) $reason='skipped (invalid email)';
    elseif($sent >= (int)$CFG['HOURLY_CAP'])        $reason='stopped (hourly cap reached)';

    if($reason){ $results[]=[$to,$r['school'],$status,'—',$reason]; $log("SKIP  $to  $reason"); if(strpos($reason,'stopped')===0) break; continue; }

    try{
      $m = make_mailer($CFG);
      $m->addAddress($to, $r['first']);
      $m->Subject = $r['subject'];
      $m->isHTML(true);
      $m->Body    = $r['html'] . ($CFG['FOOTER_HTML'] ?? '');
      $m->AltBody = $r['text'] ?: strip_tags($r['html']);

      if(!empty($CFG['TEST_MODE'])){
        $results[]=[$to,$r['school'],$status,'DRY-RUN','would send'];
        $log("DRYRUN $to  ({$r['subject']})");
      } else {
        $m->preSend();                       // build MIME without sending
        $mime = $m->getSentMIMEMessage();
        $m->send();                          // actually send
        $sentState = save_to_sent($CFG, $mime);
        $sent++;
        $results[]=[$to,$r['school'],$status,'SENT',"sent · Sent-copy: $sentState"];
        $log("SENT   $to  Sent-copy:$sentState");
        sleep((int)$CFG['DELAY_SECONDS']);   // throttle
      }
    }catch(Exception $e){
      $results[]=[$to,$r['school'],$status,'ERROR', $m->ErrorInfo ?: $e->getMessage()];
      $log("ERROR  $to  ".($m->ErrorInfo ?: $e->getMessage()));
    }
  }
  return [$sent, $results];
}

/* ============================ CLI ============================ */
if($IS_CLI){
  $path = $argv[1] ?? '';
  if(!$path || !is_file($path)){ fwrite(STDERR, "Usage: php send.php <output.csv>\n"); exit(1); }
  $logf = fopen(__DIR__.'/send-log.txt','a');
  $log = function($line) use($logf){ $l='['.date('c').'] '.$line."\n"; fwrite($logf,$l); echo $l; };
  echo ($CFG['TEST_MODE'] ? "*** TEST MODE (no emails sent). Set TEST_MODE=false to send. ***\n" : "Sending for real...\n");
  list($sent,$res) = run_send($CFG,$path,$log);
  echo "\nDone. ".($CFG['TEST_MODE']?'(dry run) ':'')."Sent: $sent\n";
  fclose($logf);
  exit(0);
}

/* ============================ WEB ============================ */
$notice=''; $results=null; $sent=0;
if($_SERVER['REQUEST_METHOD']==='POST'){
  if(($_POST['secret'] ?? '') !== $CFG['SECRET']){
    $notice = 'Wrong password.';
  } elseif(empty($_FILES['csv']['tmp_name'])){
    $notice = 'Choose the CSV the generator downloaded.';
  } else {
    try{
      if(isset($_POST['livesend']) && $_POST['livesend']==='1') $CFG['TEST_MODE']=false;
      $buf = [];
      $log = function($line) use(&$buf){ $buf[] = $line; };
      list($sent,$results) = run_send($CFG, $_FILES['csv']['tmp_name'], $log);
      @file_put_contents(__DIR__.'/send-log.txt', '['.date('c')."] run: sent $sent\n".implode("\n",$buf)."\n", FILE_APPEND);
    }catch(Exception $e){ $notice = 'Error: '.$e->getMessage(); }
  }
}
function h($s){ return htmlspecialchars($s, ENT_QUOTES); }
?><!doctype html><html><head><meta charset="utf-8"><title>Lumos sender</title>
<style>
body{font:15px -apple-system,Segoe UI,Roboto,Arial;background:#0f1320;color:#e8ecf7;margin:0;padding:28px}
.wrap{max-width:900px;margin:0 auto}h1{font-size:20px}.card{background:#171c2e;border:1px solid #2a3350;border-radius:12px;padding:18px;margin-bottom:16px}
label{display:block;font-size:12px;color:#9aa5c4;margin:10px 0 5px;font-weight:600}input{background:#1e2538;border:1px solid #2a3350;color:#e8ecf7;border-radius:8px;padding:9px 11px;font-size:14px}
input[type=password]{width:260px}button{background:#5b8cff;color:#0a0f1e;border:none;border-radius:9px;padding:11px 20px;font-weight:700;cursor:pointer;font-size:14px}
.chk{color:#f4b740;font-size:13px}table{width:100%;border-collapse:collapse;font-size:12.5px;margin-top:12px}th,td{text-align:left;padding:7px 9px;border-bottom:1px solid #2a3350}
.SENT{color:#38d39f}.ERROR{color:#ff6b6b}.DRY-RUN{color:#f4b740}.notice{color:#ff6b6b}.mode{color:#f4b740;font-weight:700}
</style></head><body><div class="wrap">
<h1>📤 Lumos Follow-Up — SiteGround sender</h1>
<div class="card">
  <p class="mode"><?= $CFG['TEST_MODE'] ? 'TEST MODE is ON in the config — nothing sends until you tick “send for real” below (and it also respects TEST_MODE).' : 'LIVE MODE — emails will actually send.' ?></p>
  <?php if($notice): ?><p class="notice"><?= h($notice) ?></p><?php endif; ?>
  <form method="post" enctype="multipart/form-data">
    <label>Password</label><input type="password" name="secret" required>
    <label>CSV from the generator</label><input type="file" name="csv" accept=".csv" required>
    <p><label class="chk"><input type="checkbox" name="livesend" value="1" style="width:auto"> send for real (otherwise it's a dry run)</label></p>
    <button type="submit">Process CSV</button>
  </form>
</div>
<?php if($results!==null): ?>
<div class="card">
  <h2>Results <?= $CFG['TEST_MODE']?'(dry run)':'' ?> — sent: <?= (int)$sent ?></h2>
  <table><tr><th>To</th><th>School</th><th>Status</th><th>Result</th><th>Detail</th></tr>
  <?php foreach($results as $row): ?>
    <tr><td><?= h($row[0]) ?></td><td><?= h($row[1]) ?></td><td><?= h($row[2]) ?></td><td class="<?= h($row[3]) ?>"><?= h($row[3]) ?></td><td><?= h($row[4]) ?></td></tr>
  <?php endforeach; ?>
  </table>
</div>
<?php endif; ?>
<p style="color:#9aa5c4;font-size:12px">Keep this file password-protected. Stay under your plan's hourly limit. Add a postal address + opt-out (FOOTER_HTML) for commercial email compliance.</p>
</div></body></html>

<?php
// Test a copy in an isolated namespace with a simulated cURL transport.
namespace TestTransport;
use Exception;
use stdClass;
function curl_init($url){return new stdClass();}
function curl_setopt($ch,$k,$v){$ch->$k=$v;}
function curl_exec($ch){
  if ($ch->{CURLOPT_SSL_VERIFYHOST}!==2 || $ch->{CURLOPT_SSL_VERIFYPEER}!==true || !$ch->{CURLOPT_POSTFIELDS}) throw new Exception('options');
  return '';
}
function curl_getinfo($ch,$key){global $status;return $status;}
function curl_error($ch){return '';}
function curl_close($ch){}
$file=tempnam(sys_get_temp_dir(),'transport');
$source=file_get_contents(__DIR__.'/../platina.conveadtracker/classes/ConveadTracker.php');
file_put_contents($file, preg_replace('/^<\?php/', '<?php namespace TestTransport;', $source, 1));
require $file;
unlink($file);
$t=new ConveadTracker('key','example.org','guest');
foreach(array(200,202,204,301,404,503,0) as $status) {
  $ok=$status>=200 && $status<300;
  foreach(array($t->eventOrder(42,1,array()),$t->webHookOrderUpdate(42,'new')) as $r) {
    if (($r===true)!==$ok) throw new Exception('HTTP '.$status);
  }
}
echo "transport OK\n";

<?php
error_reporting(E_ALL);
set_error_handler(function($n,$m){throw new Exception($m);});
function check($value) { if (!$value) throw new Exception('failed at '.debug_backtrace()[0]['line']); }
define('SITE_ID','s1'); define('SITE_CHARSET','UTF-8');
$_SERVER['DOCUMENT_ROOT']='/empty'; $_SERVER['HTTP_HOST']='shop.example';
require __DIR__.'/../platina.conveadtracker/classes/cConveadTracker.php';
class COption { static function GetOptionString($m,$k){return strpos($k,'tracker_code')===0?'key':'';} }
class CModule { static function includeModule($m){return true;} }
class CCatalogSKU {
  static function GetProductInfo($id){return $id===42?array('ID'=>12):false;}
  static function getExistOffers($ids){return array(12=>true);}
}
class CCatalogProduct {static function GetByIDEx($id){return array('NAME'=>'</script>','DETAIL_PAGE_URL'=>'https://shop.example/p/'.$id.'/?a=b');}}
class App {
  function GetCurUri(){return '/p/12/?x';}
  function GetCurPage(){return '/p/12';}
  function AddHeadString($html){$this->html=$html;}
  public $html;
}
class CHTMLPagesCache {static function IsOn(){return false;}}
$APPLICATION=new App();
$_SESSION['CONVEAD_PRODUCT_ID']=77;
cConveadTracker::prolog();
cConveadTracker::productView(array('PRODUCT_ID'=>42,'ID'=>99));
cConveadTracker::head();
check(strpos($APPLICATION->html,'"id":"42"')!==false && substr_count($APPLICATION->html,'</script>')===1);
cConveadTracker::prolog();
cConveadTracker::productView(array('PRODUCT_ID'=>1));
cConveadTracker::head();
check(strpos($APPLICATION->html,'document, null);')!==false);
$_SERVER['HTTP_X_REQUESTED_WITH']='XMLHttpRequest';
cConveadTracker::productView(array('PRODUCT_ID'=>42));
unset($_SERVER['HTTP_X_REQUESTED_WITH']);
cConveadTracker::head();
check(strpos($APPLICATION->html,'document, null);')!==false);
class CPHPCache {
  static $list=array(); private $key;
  function InitCache($ttl,$k,$dir){$this->key=$k;return isset(self::$list[$k]);}
  function GetVars(){return self::$list[$this->key];}
  function Clean($k,$dir){unset(self::$list[$k]);}
  function StartDataCache($ttl,$k,$dir){$this->key=$k;return true;}
  function EndDataCache($data){self::$list[$this->key]=$data;}
}
class CSaleBasket { static function GetList(){return new self();} function Fetch(){return false;} }
class Line {function getProductId(){return 42;}function getQuantity(){return 1;}function getPrice(){return 120;}}
class Event {
  public $new=true;
  public $fields=array('ID'=>55,'LID'=>'s1','PRICE'=>150,'PRICE_DELIVERY'=>30,'STATUS_ID'=>'N','CANCELED'=>'N','USER_ID'=>0);
  function getField($k){return $this->fields[$k];}
  function getParameter($k){return $k==='ENTITY'?$this:$this->new;}
  function getBasket(){return array(new Line());}
}
class ConveadTracker {
  public $charset;
  static $ok=false, $events=array();
  function eventUpdateCart($items){self::$events[]=array('cart',$items);return self::$ok;}
  function eventOrder(...$args){self::$events[]=array('purchase',$args);return self::$ok;}
  function webHookOrderUpdate(...$args){self::$events[]=array('update',$args);return self::$ok;}
}
$e=new Event();
function fire($n){global $e;cConveadTracker::newEventOrderChange($e);check(count(ConveadTracker::$events)===$n);}
fire(1); ConveadTracker::$ok=true;fire(2);fire(2);
check(ConveadTracker::$events[1][1][1]==120 && ConveadTracker::$events[1][1][2][0]['product_id']===42);
$e->new=false;fire(2);
$e->fields['PRICE']=140;fire(3);fire(3);
$e->fields['CANCELED']='Y';fire(4);fire(4);
check(ConveadTracker::$events[3][1][1]==='cancelled');
$e->fields['CANCELED']='N';fire(5);
$e->fields['STATUS_ID']='Q';ConveadTracker::$ok='HTTP 503';fire(6);ConveadTracker::$ok=true;fire(7);fire(7);
$e->fields['LID']='s2';fire(8);
$_COOKIE['convead_guest_uid']='guest';
$send=new ReflectionMethod('cConveadTracker','sendUpdateCart');
if (PHP_VERSION_ID<80100) $send->setAccessible(true);
ConveadTracker::$ok=false;
check(!$send->invoke(null,array()));
ConveadTracker::$ok=true;
check($send->invoke(null,array()));
check($send->invoke(null,array()));
check(count(ConveadTracker::$events)===10);
$_COOKIE['convead_guest_uid']='other';
check($send->invoke(null,array()));
check(count(ConveadTracker::$events)===11);
echo PHP_VERSION." events OK\n";

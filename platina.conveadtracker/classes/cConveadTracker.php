<?php

class cConveadTracker {

  public static $MODULE_ID = 'platina.conveadtracker';

  private static $product = null;

  public static function productView($arResult) {
    global $APPLICATION;
    if (!self::getCurlUri() || !CModule::includeModule('catalog')) return true;
    $id = (int)(!empty($arResult['PRODUCT_ID']) ? $arResult['PRODUCT_ID'] : (isset($arResult['ID']) ? $arResult['ID'] : 0));
    if ($id <= 0) return true;
    $parent = is_callable(array('CCatalogSKU', 'GetProductInfo')) ? CCatalogSKU::GetProductInfo($id) : false;
    $product = CCatalogProduct::GetByIDEx($parent ? $parent['ID'] : $id);
    if (empty($product['DETAIL_PAGE_URL'])) return true;
    $path = rtrim(rawurldecode((string)parse_url($product['DETAIL_PAGE_URL'], PHP_URL_PATH)), '/');
    if (!$path || $path !== rtrim(rawurldecode($APPLICATION->GetCurPage()), '/')) return true;
    $offers = !$parent && is_callable(array('CCatalogSKU', 'getExistOffers')) ? CCatalogSKU::getExistOffers(array($id)) : array();
    $pending = !empty($offers[$id]);
    if (!$parent && !is_callable(array('CCatalogSKU', 'getExistOffers')) && is_callable(array('CCatalogSKU', 'IsExistOffers'))) {
      $pending = CCatalogSKU::IsExistOffers($id);
    }
    if (!self::$product || $parent || !self::$product['offer']) {
      self::$product = array('id' => (string)$id, 'name' => $product['NAME'], 'offer' => (bool)$parent, 'pending' => $pending);
    }
    return true;
  }

  public static function updateCartWithCoupon() {  
    $items = self::getItemsByProperty(array(
        'FUSER_ID' => CSaleBasket::GetBasketUserID(),
        'LID' => SITE_ID,
        'ORDER_ID' => 'NULL',
        'DELAY' => 'N',
        'CAN_BUY' => 'Y'
      )
    );
    self::sendUpdateCart($items);
    return true;
  }

  /* колбек обновления товаров корзины для новых версий */
  public static function newEventUpdateCart($basket) {
    // проверяем, что не включена поддержка старых событий
    if (COption::GetOptionString('sale', 'expiration_processing_events') == 'Y') return true;
    if (is_callable(array($basket, 'getParameter'))) $basket = $basket->getParameter('ENTITY');
    if (!is_object($basket) || !is_callable(array($basket, 'getFUserId')) || !$basket->getFUserId()) return true;
    if (is_callable(array($basket, 'getOrderId')) && $basket->getOrderId()) return true;
    $items = self::getItemsByProperty(array(
        'FUSER_ID' => $basket->getFUserId(),
        'LID' => SITE_ID,
        'ORDER_ID' => 'NULL',
        'DELAY' => 'N',
        'CAN_BUY' => 'Y'
      )
    );
    self::sendUpdateCart($items);
    return true;
  }

  /* колбек обновления количества товаров корзины для новых версий */
  public static function newEventSetQtyCart($basketItem, $field, $value) {
    return true;
  }

  /* колбек обновления корзины */
  public static function updateCart($id, $arFields = false) {
    if (COption::GetOptionString('sale', 'expiration_processing_events') == 'N') return true;
    if (!CModule::includeModule('catalog') || !class_exists('CCatalogSku')) return true;
    if (is_callable(array($id, 'getParameter'))) $id = $id->getParameter('ENTITY');
    if (is_object($id)) {
      if (is_callable(array($id, 'getCollection')) && ($collection = $id->getCollection())) {
        if (is_callable(array($collection, 'getOrderId')) && $collection->getOrderId()) return true;
        if (is_callable(array($collection, 'getFUserId')) && $collection->getFUserId() == CSaleBasket::GetBasketUserID()) return self::updateCartWithCoupon();
      }
      return true;
    }
    if ($arFields && !is_array($arFields)) return true;
    if ($arFields && !isset($arFields['PRODUCT_ID']) && !isset($arFields['QUANTITY']) && !isset($arFields['DELAY'])) return true;
    if ($arFields && isset($arFields['ORDER_ID'])) return true; // покупка
    $basket = CSaleBasket::GetByID($id);
    if (empty($basket['FUSER_ID']) || !empty($basket['ORDER_ID'])) return true;
    $items = self::getItemsByProperty(array(
        'FUSER_ID' => $basket['FUSER_ID'],
        'LID' => SITE_ID,
        'ORDER_ID' => 'NULL',
        'DELAY' => 'N',
        'CAN_BUY' => 'Y'
      )
    );
    self::sendUpdateCart($items);
    return true;
  }
  
  /* колбек покупки и изменения статуса заказа для новых версий */
  public static function newEventOrderChange($event) {
    $order = $event->getParameter("ENTITY");
    $is_new = $event->getParameter("IS_NEW");
    $data = self::getOrderDataFromObject($order);
    if (!$data->order_id) return true;
    if ($is_new === true || $is_new === 'Y' || $is_new === 1) self::sendPurchase($data->order_id, $data);
    else self::sendChange($data);
    return true;
  }

  public static function order($order_id, $fuserID, $order, $is_new = null) {
    if ($is_new === null || $is_new === true || $is_new === 'Y') self::sendPurchase($order_id);
    elseif ($data = self::getOrderData($order_id)) self::sendChange($data);
    return true;
  }

  /* колбек покупки в один клик */
  public static function orderOneClick($order_id, $order, $params) {
    if (\Bitrix\Main\Loader::includeModule('platina.conveadtracker') && class_exists('\cConveadTracker') && is_callable(array('\cConveadTracker', 'order'))) {
      self::sendPurchase($order_id);
    }
    return true;
  }

  /* колбек изменения статуса заказа */
  public static function orderSetState($order_id, $state) {
    if ($data = self::getOrderData($order_id)) {
      if ($data->cancelled !== 'Y') $data->state = self::switchState($state);
      self::sendChange($data);
    }
    return true;
  }

  public static function orderDelete($site_id, $order_id) {
    $data = (object)array('order_id' => $order_id, 'lid' => $site_id, 'state' => 'cancelled', 'items' => array());
    return self::sendChange($data);
  }

  // Cache only the most recent accepted snapshot, so A -> B -> A is preserved.
  private static function orderKey($data) {
    return 'cnv_'.sha1(self::getAppKey($data->lid).'|'.$data->lid.'|'.$data->order_id);
  }

  private static function snapshot($data) {
    if ($data->state === 'cancelled') return 'cancelled';
    $rows = array();
    foreach ($data->items as $item) {
      $rows[] = array((string)$item['product_id'], (float)$item['qnt'], (float)$item['price']);
    }
    sort($rows);
    return sha1(serialize(array((string)$data->state, (float)$data->revenue, $rows)));
  }

  private static function readOrder($key) {
    $cache = new CPHPCache();
    return $cache->InitCache(86400, $key, '/convead/orders/'.substr($key, 4, 2)) ? $cache->GetVars() : array();
  }

  private static function remember($key, $data, $purchased) {
    $dir = '/convead/orders/'.substr($key, 4, 2);
    $cache = new CPHPCache();
    $cache->Clean($key, $dir);
    if ($cache->StartDataCache(86400, $key, $dir)) {
      $cache->EndDataCache(array('snapshot' => self::snapshot($data), 'purchased' => $purchased));
    }
  }

  private static function sendChange($data) {
    if (!$data->order_id || !($tracker = self::getTracker($data->lid))) return false;
    $key = self::orderKey($data);
    $last = self::readOrder($key);
    if (isset($last['snapshot']) && $last['snapshot'] === self::snapshot($data)) return true;
    $ok = $data->state === 'cancelled'
      ? $tracker->webHookOrderUpdate($data->order_id, 'cancelled')
      : $tracker->webHookOrderUpdate($data->order_id, $data->state, $data->revenue, $data->items ?: false);
    if ($ok === true) self::remember($key, $data, !empty($last['purchased']));
    return $ok === true;
  }

  /* устаревший колбек события link */
  public static function view() {
    return true;
  }

  public static function prolog() {
    self::$product = null;
    unset($_SESSION['CONVEAD_PRODUCT_ID'], $_SESSION['CONVEAD_PRODUCT_NAME'], $_SESSION['CONVEAD_PRODUCT_URL']);
  }

  private static function jsValue($value) {
    if (strcasecmp(SITE_CHARSET, 'UTF-8') !== 0) {
      array_walk_recursive($value, function (&$v) {
        if (is_string($v)) $v = iconv(SITE_CHARSET, 'UTF-8//IGNORE', $v);
      });
    }
    return json_encode($value, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
  }

  /*  колбек для вставки основного кода widget.js */
  public static function head() {
    if (!self::getCurlUri()) return true;
    if (!($app_key = self::getAppKey())) return false;

    if (CHTMLPagesCache::IsOn())
    {
      $frame = new \Bitrix\Main\Page\FrameHelper('platina_conveadtracker');
      $frame->begin();
      $actionType = \Bitrix\Main\Context::getCurrent()->getServer()->get('HTTP_BX_ACTION_TYPE');
      /*if ($actionType == 'get_dynamic') */echo self::getHeadScript($app_key);
      $frame->beginStub();
      $frame->end();
    }
    else
    {
      global $APPLICATION;
      $APPLICATION->AddHeadString(self::getHeadScript($app_key), false, true);
    }

    return true;
  }

  private static function sendPurchase($order_id, $order_data = null) {
    if (!$order_data || empty($order_data->items)) $order_data = self::getOrderData($order_id);
    if (!$order_data || empty($order_data->items)) return false;
    $key = self::orderKey($order_data);
    $last = self::readOrder($key);
    if (!empty($last['purchased'])) return true;
    unset($_SESSION['cnv_old_cart']);
    $visitor_info = $order_data->uid ? self::getVisitorInfo($order_data->uid) : array();
    if ($phone_name = self::getPhoneCode() and !empty($_POST[$phone_name])) $visitor_info['phone'] = $_POST[$phone_name];
    if (!$tracker = self::getTracker($order_data->lid, self::getUid(), $order_data->uid, $visitor_info)) return false;

    $ok = $tracker->eventOrder($order_data->order_id, $order_data->revenue, $order_data->items, $order_data->state);
    if ($ok === true) self::remember($key, $order_data, true);
    return $ok === true;
  }

  /* получение информации о зарегистрированном пользователе */
  private static function getVisitorInfo($id) {
    if ($usr = CUser::GetByID($id)) {
      $user = $usr->Fetch();
      if (!$user) return array();

      $visitor_info = array();
      $user['NAME'] && $visitor_info['first_name'] = $user['NAME'];
      $user['LAST_NAME'] && $visitor_info['last_name'] = $user['LAST_NAME'];
      $user['EMAIL'] && $visitor_info['email'] = $user['EMAIL'];
      $user['PERSONAL_PHONE'] && $visitor_info['phone'] = $user['PERSONAL_PHONE'];
      
      if ($user['PERSONAL_BIRTHDAY']) {
        $dates = array_reverse(explode('.', $user['PERSONAL_BIRTHDAY']));
        $visitor_info['date_of_birth'] = implode('-', $dates);
      }
      
      $user['PERSONAL_GENDER'] && $visitor_info['gender'] = ($user['PERSONAL_GENDER'] == 'M' ? 'male' : 'female');

      if(file_exists($_SERVER['DOCUMENT_ROOT'].'/bitrix/php_interface/include/helper/ConveadHelper.php'))
      {
        include_once $_SERVER['DOCUMENT_ROOT'].'/bitrix/php_interface/include/helper/ConveadHelper.php';
        if (method_exists('ConveadHelper', 'GetAddInfo')) $visitor_info = ConveadHelper::GetAddInfo($id,$visitor_info,$user);
      }

      return $visitor_info;
    } else return array();
  }

  /* вставка widget.js */
  private static function getHeadScript($app_key) {
    if (!$app_key) return;

    global $USER;
    global $APPLICATION;

    $visitor_info = array();
    $visitor_uid = false;
    if ($USER and $USER->GetID() and $visitor_info = self::getVisitorInfo($USER->GetID())) $visitor_uid = $USER->GetID();

    $settings = array('app_key' => $app_key);
    if ($visitor_uid) $settings['visitor_uid'] = (string)$visitor_uid;
    if ($visitor_info) $settings['visitor_info'] = $visitor_info;
    $json = self::jsValue($settings);
    if (!$json) $json = self::jsValue(array('app_key' => $app_key));
    $product = self::$product ? self::jsValue(self::$product) : 'null';
    $js_view_product = str_replace('__CONVEAD_PRODUCT__', $product ?: 'null', file_get_contents(__DIR__.'/product_view.js'));
    $app_key = rawurlencode($app_key);
    $js = "
<!-- Convead Widget -->
<script>
  window.ConveadSettings = $json;
  (function(w,d,c){w[c]=w[c]||function(){(w[c].q=w[c].q||[]).push(arguments)};var ts = (+new Date()/86400000|0)*86400;var s = d.createElement('script');s.type = 'text/javascript';s.async = true;s.charset = 'utf-8';s.src = 'https://tracker.convead.io/widgets/'+ts+'/widget-$app_key.js';var x = d.getElementsByTagName('script')[0];x.parentNode.insertBefore(s, x);})(window,document,'convead');
  $js_view_product
</script>
<!-- /Convead Widget -->";

    return $js;
  }

  /* получение объекта заказа */
  private static function getOrderDataFromObject($order) {
    $id = $order->getField('ID');
    if (!$id) return (object)array('order_id' => false);
    $items = self::getItemsByOrderId($id);
    $ret = new stdClass();
    $ret->order_id = $id;
    $ret->revenue = $order->getField('PRICE') - (float)$order->getField('PRICE_DELIVERY');
    if (!$items && is_callable(array($order, 'getBasket')) && ($basket = $order->getBasket())) {
      foreach ($basket as $line) {
        $items[] = array('product_id' => $line->getProductId(), 'qnt' => $line->getQuantity(), 'price' => $line->getPrice());
      }
    }
    $ret->items = $items;
    $ret->lid = $order->getField('LID');
    $ret->uid = $order->getField('USER_ID');
    $ret->cancelled = $order->getField('CANCELED');
    $ret->state = $ret->cancelled === 'Y' ? 'cancelled' : self::switchState($order->getField('STATUS_ID'));
    return $ret;
  }

  /* получение объекта заказа */
  private static function getOrderData($order_id) {
    $order = CSaleOrder::GetByID(intval($order_id));
    if (empty($order['ID'])) return false;
    $items = self::getItemsByOrderId($order['ID']);

    /* сделана пкупка в один клик, но состав заказа отсутствует */
    if (count($items) == 0 and !empty($_REQUEST['ELEMENT_ID']) and $pr_price = CCatalogProduct::GetOptimalPrice($_REQUEST['ELEMENT_ID'])) {
      $items = array(
        array(
          'product_id' => $_REQUEST['ELEMENT_ID'],
          'qnt' => 1,
          'price' => $pr_price['DISCOUNT_PRICE']
        )
      );
    }

    $ret = new stdClass();
    $ret->order_id = $order['ID'];
    $ret->revenue = $order['PRICE'] - (isset($order['PRICE_DELIVERY']) ? $order['PRICE_DELIVERY'] : 0);
    $ret->items = $items;
    $ret->lid = $order['LID'];
    $ret->uid = $order['USER_ID'];
    $ret->cancelled = $order['CANCELED'];
    $ret->state = $ret->cancelled === 'Y' ? 'cancelled' : self::switchState($order['STATUS_ID']);
    return $ret;
  }

  /* замена статусов на предустановленные */
  private static function switchState($state) {
    $file = $_SERVER['DOCUMENT_ROOT'].'/bitrix/php_interface/include/helper/ConveadHelper.php';
    if (is_file($file)) include_once $file;
    if (is_callable(array('ConveadHelper', 'MapOrderState'))) $state = ConveadHelper::MapOrderState($state);
    switch ($state) {
      case 'N':
        $state = 'new';
        break;
    }
    return $state;
  }

  private static function sendUpdateCart($items = array()) {
    global $USER;
    $user_id = $USER && $USER->GetID() ? $USER->GetID() : false;

    $visitor_uid = false;
    $visitor_info = false;
    $visitor_info = $user_id ? self::getVisitorInfo($user_id) : array();
    if ($visitor_info || $user_id !== FALSE) $visitor_uid = $user_id;

    $guest_uid = self::getUid();

    if (!$guest_uid and !$visitor_uid) return false;

    // исключить повторный вызов события
    $snapshot = sha1(serialize(array(self::getAppKey(), SITE_ID, $guest_uid, $visitor_uid, $items)));
    if (isset($_SESSION['cnv_old_cart']) && $_SESSION['cnv_old_cart'] === $snapshot) return true;
    if (!$tracker = self::getTracker(false, $guest_uid, $visitor_uid, $visitor_info)) return false;
    if ($tracker->eventUpdateCart($items) !== true) return false;
    $_SESSION['cnv_old_cart'] = $snapshot;
    return true;
  }

  private static function getItemsByOrderId($order_id) {
    $property = array(
      'ORDER_ID' => $order_id,
      'CAN_BUY' => 'Y'
    );
    $orders = CSaleBasket::GetList(array(), $property, false, false, array());
    $items = array();
    while ($order = $orders->Fetch()) {
      $item['product_id'] = $order['PRODUCT_ID'];
      $item['qnt'] = $order['QUANTITY'];
      $item['price'] = $order['PRICE'];
      $items[] = $item;
    }
    return $items;
  }

  private static function getItemsByProperty($property) {
    $dbBasketItems = CSaleBasket::GetList(array(), $property, false, false, array(
      'ID',
      'PRODUCT_ID',
      'QUANTITY',
      'PRICE',
      'DISCOUNT_PRICE',
      'WEIGHT'
    ));
    
    // получение цен с учетом скидок правил корзины для D7
    $prices = array();
    if (class_exists('Bitrix\Sale\Basket') && class_exists('Bitrix\Sale\Discount\Context\Fuser')) {
      $basket = \Bitrix\Sale\Basket::loadItemsForFUser(
        \Bitrix\Sale\Fuser::getId(),
        \Bitrix\Main\Context::getCurrent()->getSite()
      );
      $fuser = new \Bitrix\Sale\Discount\Context\Fuser($basket->getFUserId(true));
      $discounts = \Bitrix\Sale\Discount::buildFromBasket($basket, $fuser);
      if ($discounts) {
        $discounts->calculate();
        $result = $discounts->getApplyResult(true);
        $prices = $result['PRICES']['BASKET'];
      }
    }
    
    $items = array();
    while ($arBasketItems = $dbBasketItems->Fetch()) {
      $id = $arBasketItems['ID'];
      $items[] = array(
        'product_id' => $arBasketItems['PRODUCT_ID'],
        'qnt' => $arBasketItems['QUANTITY'],
        'price' => (isset($prices[$id]) ? $prices[$id]['PRICE'] : $arBasketItems['PRICE'])
      );
    }
    return $items;
  }

  private static function getUid() {
    return !empty($_COOKIE['convead_guest_uid']) ? $_COOKIE['convead_guest_uid'] : false;
  }

  private static function getCurlUri() {
    global $APPLICATION;
    if (defined('ADMIN_SECTION') && ADMIN_SECTION === true) return false;
    $url = $APPLICATION->GetCurUri();
    if (preg_match('~^/(bitrix|admin|ajax)/~i', $url)) return false;
    if (isset($_SERVER['HTTP_BX_ACTION_TYPE']) && $_SERVER['HTTP_BX_ACTION_TYPE'] === 'get_dynamic' && !self::startsWith($url, '/bitrix/')) return $url;
    if (self::endsWith($url, 'ajax.php?UPDATE_STATE') or (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') or self::startsWith($url, '/bitrix/') or self::startsWith($url, '/ajax/') or self::startsWith($url, '/admin/') or !empty($_SERVER['HTTP_BX_AJAX'])) return false;
    else return $url;
  }

  private static function getPhoneCode() {
    if ($phone = COption::GetOptionString(self::$MODULE_ID, 'phone_code_'.SITE_ID, '')) return $phone;
    elseif ($single_phone = COption::GetOptionString(self::$MODULE_ID, 'phone_code', '')) return $single_phone;
    else return false;
  }

  private static function getAppKey($site_id = false) {
    if ($site_id === false) $site_id = SITE_ID;
    if ($app_key = COption::GetOptionString(self::$MODULE_ID, 'tracker_code_'.$site_id, '')) return $app_key;
    elseif ($single_app_key = COption::GetOptionString(self::$MODULE_ID, 'tracker_code', '')) return $single_app_key;
    else return false;
  }

  private static function getTracker($site_id = false, $guest_uid = false, $visitor_uid = false, $visitor_info = false) {
    if (!($app_key = self::getAppKey($site_id))) return false;
    $tracker = new ConveadTracker($app_key, self::getDomain(), $guest_uid, $visitor_uid, $visitor_info, false, self::getDomain());
    $tracker->charset = SITE_CHARSET;
    return $tracker;
  }

  private static function getDomain() {
    // Without port
    $domain = !empty($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : (!empty($_SERVER['SERVER_NAME']) ? $_SERVER['SERVER_NAME'] : SITE_SERVER_NAME);
    return explode(':', $domain, 2)[0];
  }

  private static function startsWith($haystack, $needle) {
    return $needle === '' || strpos($haystack, $needle) === 0;
  }

  private static function endsWith($haystack, $needle) {
    return $needle === '' || substr($haystack, -strlen($needle)) === $needle;
  }

  private static function contains($haystack, $needle) {
    return $needle === '' || strpos($haystack, $needle) !== false;
  }

}
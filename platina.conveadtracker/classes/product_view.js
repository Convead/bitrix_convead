(function (w, d, server) {
  function report() {
    if (w.__conveadProductSent || typeof w.convead !== 'function') return;
    var markers = d.querySelectorAll('[data-convead-product-id]');
    if (markers.length > 1) return;
    var id = markers.length ? markers[0].getAttribute('data-convead-product-id') : null;
    if (!markers.length) {
      // Restrict automatic detection to one detail component, never a product list.
      var roots = d.querySelectorAll('.catalog_detail[itemscope][itemtype$="/Product"]');
      if (roots.length === 1) {
        var component = roots[0].querySelector('.item_main_info[id^="bx_"]');
        if (component && /^bx_\d+_\d+$/.test(component.id)) {
          var parent = component.id.split('_').pop();
          var obj = w['ob' + component.id];
          if (obj && obj.offers && obj.offers.length) {
            var selected = obj.offers[obj.offerNum];
            if (!selected) return;
            id = selected.ID;
          } else if (roots[0].querySelector('[id$="_skudiv"]')) {
            if (!server || !server.offer) return;
          } else if (roots[0].querySelector('#bx_basket_div_' + parent)) {
            id = parent;
          }
        }
      }
      if (!id && server && !server.pending) id = server.id;
    }
    if (!/^[1-9]\d*$/.test(String(id))) return;
    var heading = d.querySelector('h1');
    w.__conveadProductSent = true;
    w.convead('event', 'view_product', {
      product_id: String(id),
      product_name: heading ? heading.textContent.trim() : (server && server.name || d.title),
      product_url: w.location.protocol + '//' + w.location.host + w.location.pathname
    });
  }
  if (d.readyState === 'loading') d.addEventListener('DOMContentLoaded', report);
  else report();
  w.addEventListener('load', report);
  if (w.BX && w.BX.addCustomEvent) w.BX.addCustomEvent('onFrameDataReceived', report);
})(window, document, __CONVEAD_PRODUCT__);

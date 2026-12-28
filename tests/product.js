const vm = require('vm'), assert = require('assert'), fs = require('fs');
const js = fs.readFileSync(__dirname+'/../platina.conveadtracker/classes/product_view.js','utf8');
function page(server, marker, obj, count=1) {
  const events=[], hooks=[];
  const w = {location:{protocol:'https:',host:'shop.example',pathname:'/bracelet/'},
    convead(...args){events.push(args)}, obbx_123_672:obj,
    addEventListener(k,f){hooks.push(f)}, BX:{addCustomEvent(k,f){hooks.push(f)}}};
  const root={querySelector(q){return q.startsWith('.') ? {id:'bx_123_672'} : q.startsWith('#') || !!obj}};
  const d={readyState:'loading', addEventListener(k,f){hooks.push(f)},querySelector(){return {textContent:' Name '}},
    querySelectorAll(q){return q.startsWith('[') ? marker.map(x=>({getAttribute(){return x}})) : Array(count).fill(root)}};
  for(let i=0;i<2;i++) vm.runInNewContext(js,{window:w,document:d,__CONVEAD_PRODUCT__:server});
  hooks.forEach(f=>f());
  assert(events.length<=1);
  if (!events.length) return null;
  const [kind,name,p]=events[0];
  assert.equal(kind,'event');assert.equal(name,'view_product');assert.equal(p.product_url,'https://shop.example/bracelet/');
  return p.product_id;
}
const sku={offers:[{ID:'32042'},{ID:'32074'}],offerNum:1};
assert.equal(page(null,[],sku),'32074');
assert.equal(page({id:672},[],sku),'32074');
assert.equal(page(null,['42'],sku),'42');
assert.equal(page(null,['42','43'],sku),null);
assert.equal(page(null,[],null),'672');
assert.equal(page(null,[],{},1),null);
assert.equal(page(null,[],sku,2),null);
assert.equal(page(null,[],null,0),null);
assert.equal(page({id:'72'},[],null,0),'72');
assert.equal(page({id:'72',pending:true},[],null,0),null);
console.log('10 product scenarios OK');

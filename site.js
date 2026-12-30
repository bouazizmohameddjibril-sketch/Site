const {menu,t}=JSON.parse(document.getElementById('pageData').textContent);
const byId=new Map(menu.map(m=>[Number(m.id),m]));
const cart=new Map();
const dialog=document.getElementById('cartDialog');
const lines=document.getElementById('cartLines');
const type=document.getElementById('orderType');
const address=document.getElementById('address');
let category='all';
function filterMenu(){
  const q=document.getElementById('search').value.toLocaleLowerCase().trim();
  let count=0;
  document.querySelectorAll('.dish').forEach(el=>{
    const visible=(category==='all'||el.dataset.cat===category)&&(!q||el.textContent.toLocaleLowerCase().includes(q));
    el.hidden=!visible;
    if(visible) count++;
  });
  document.getElementById('noResults').hidden=count>0;
}
document.getElementById('tabs').addEventListener('click',e=>{
  const btn=e.target.closest('button[data-cat]');
  if(!btn)return;
  category=btn.dataset.cat;
  document.querySelectorAll('#tabs button').forEach(b=>b.classList.toggle('selected',b===btn));
  filterMenu();
});
document.getElementById('search').addEventListener('input',filterMenu);
function renderCart(){
  lines.replaceChildren();
  let qty=0,total=0;
  for(const [id,n] of cart){
    const m=byId.get(id);
    if(!m)continue;
    qty+=n; total+=Number(m.price)*n;
    const row=document.createElement('div'); row.className='cart-line';
    const name=document.createElement('span'); name.textContent=m.name+' · '+(Number(m.price)*n)+' '+t.currency;
    row.append(name);
    for(const [label,delta] of [['−',-1],['+',1]]){
      const b=document.createElement('button'); b.type='button'; b.textContent=label;
      b.setAttribute('aria-label',label+' '+m.name);
      b.onclick=()=>{const next=n+delta;if(next<=0)cart.delete(id);else cart.set(id,Math.min(99,next));renderCart()};
      row.append(b);
    }
    lines.append(row);
  }
  document.getElementById('badge').textContent=qty;
  document.getElementById('checkout').hidden=qty===0;
  if(!qty)lines.textContent=t.emptyCart;
  document.getElementById('itemsInput').value=JSON.stringify([...cart].map(([id,qty])=>({id,qty})));
  document.getElementById('total').textContent=(total+(qty&&type.value==='delivery'?100:0))+' '+t.currency;
}
document.querySelectorAll('[data-add]').forEach(b=>b.addEventListener('click',()=>{
  const id=Number(b.dataset.add);cart.set(id,Math.min(99,(cart.get(id)||0)+1));renderCart();
  const old=b.textContent;b.textContent='✓';setTimeout(()=>{b.textContent=old},700);
}));
document.getElementById('openCart').onclick=()=>{renderCart();dialog.showModal()};
document.getElementById('closeCart').onclick=()=>dialog.close();
function updateType(){address.hidden=type.value!=='delivery';address.required=!address.hidden;renderCart()}
type.onchange=updateType;
updateType();
document.getElementById('share').onclick=async()=>{
  const url=new URL('index.php',location.href).href;
  try{
    if(navigator.share) await navigator.share({title:'DAR EL HATAB',url});
    else if(navigator.clipboard) {await navigator.clipboard.writeText(url);alert(t.copied)}
    else window.prompt(t.copyBtn,url);
  }catch(e){}
};
document.getElementById('qr').onclick=()=>{
  const image=document.getElementById('qrImage');
  if(!image.src || image.src===location.href){
    const url=new URL('index.php',location.href).href;
    image.src='https://api.qrserver.com/v1/create-qr-code/?size=130x130&data='+encodeURIComponent(url);
  }
  image.hidden=!image.hidden;
};

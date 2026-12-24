(()=>{const $=(q,e=document)=>e.querySelector(q),$$=(q,e=document)=>[...e.querySelectorAll(q)],base=document.body.dataset.base,T=$('#toast');
const toast=m=>{T.textContent=m;T.classList.add('on');clearTimeout(toast.t);toast.t=setTimeout(()=>T.classList.remove('on'),2600)};
$('.bg')?.addEventListener('click',e=>{const o=$('#nav').classList.toggle('on');e.currentTarget.setAttribute('aria-expanded',o)});
$('#js')?.addEventListener('change',e=>location=e.target.value);
document.addEventListener('click',e=>{const b=e.target.closest('button');
if(b?.dataset.t){const g=b.parentNode.dataset.tabs;$$('button',b.parentNode).forEach(x=>x.setAttribute('aria-pressed',x===b));$$(`[data-p^="${g}-"]`).forEach(p=>p.hidden=p.dataset.p!==`${g}-${b.dataset.t}`)}
if(b?.hasAttribute('data-copy')){const p=$$('[data-p^="cite-"]').find(x=>!x.hidden);(navigator.clipboard?.writeText(p.textContent)||Promise.reject()).then(()=>toast(T.dataset.copied),()=>{getSelection().selectAllChildren(p);toast(T.dataset.sel)})}
if(b?.dataset.pdf){const x=$('#pdfbox');if(!x.firstChild){const f=document.createElement('iframe');f.className='pdfv';f.title=b.dataset.title;f.src=b.dataset.pdf;x.append(f)}x.hidden=!x.hidden;if(!x.hidden)x.scrollIntoView({block:'start'})}
const i=e.target.closest('.gal img');if(i){const d=document.createElement('dialog');d.className='zoom';const m=new Image;m.src=i.dataset.full||i.src;m.alt=i.alt;d.append(m);d.onclick=()=>d.close();d.onclose=()=>d.remove();document.body.append(d);d.showModal()}});
$$('.gal img').forEach(i=>{i.tabIndex=0;i.setAttribute('role','button');i.addEventListener('keydown',e=>{if(e.key==='Enter')i.click()})});
$('input[data-max]')?.addEventListener('change',e=>{const f=e.target.files[0];if(f&&f.size>e.target.dataset.max*1048576){e.target.value='';toast(e.target.dataset.msg)}});
const a=$('[data-art]')?.dataset.art||0;addEventListener('load',()=>setTimeout(()=>{fetch(base+'/say',{method:'POST',body:new URLSearchParams({a}),keepalive:true}).then(r=>r.json()).then(r=>{if(r&&$('#vd'))$('#vd').textContent=`${r.views} / ${r.downloads}`}).catch(()=>{})},1500));})();

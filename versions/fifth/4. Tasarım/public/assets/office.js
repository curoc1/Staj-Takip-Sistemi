'use strict';
window.stsPage.register(view=>{
 const $=s=>document.querySelector(s);
 const query=new URLSearchParams(location.search);
 const conceal=()=>document.querySelectorAll('.cred-reveal[open]').forEach(el=>el.open=false);
 view.on(document,'visibilitychange',()=>{if(document.hidden)conceal()});
 view.on(window,'pagehide',conceal);
 const launch=$('[data-open-create="find-student"]'), find=$('#find-student'), box=$('#find-box');
 if(launch && find && box) {
   const panel=$('[data-find-results]'), status=$('[data-find-status]');
   let timer, req;
   const reset=()=>{clearTimeout(timer);req?.abort();panel.replaceChildren();status.textContent='En az iki karakter yazın.'};
   view.on(document,'keydown',e=>{
     if ((e.ctrlKey||e.metaKey)&&e.key.toLowerCase()==='k'&&!$('dialog[open]')) {
       e.preventDefault(); launch.click()
     }
   });
   view.on(launch,'click',()=>box.focus());
   view.on(find,'close',reset);view.cleanup(reset);
   view.on(box,'input',()=>{
     reset();
     const q=box.value.trim(); if(q.length<2)return;
     status.textContent='Aranıyor…';
     timer=setTimeout(async()=>{
       const current=new AbortController();req=current;
       try {
         const res=await fetch('/api/ogrenci-bul?'+new URLSearchParams({q}),{headers:{Accept:'application/json'},cache:'no-store',signal:current.signal});
         if(!res.ok)throw Error();
         const data=await res.json();
         if(current.signal.aborted||view.signal.aborted)return;
         status.textContent=!data.count?'Eşleşen öğrenci bulunamadı.':data.count+' öğrenci bulundu.'+(data.count>5?' İlk 5 kayıt gösteriliyor.':'');
         for(const r of data.rows){
           const a=document.createElement('a'),n=document.createElement('strong'),c=document.createElement('span');
           n.textContent=r.name+' · '+r.number;c.textContent=[r.label,r.school,r.workplace||'Atama bekliyor'].join(' · ');
           a.href='/students/'+r.id;a.append(n,c);panel.append(a);
         }
       } catch(e){ if(!current.signal.aborted)status.textContent='Arama tamamlanamadı. Listeyi açarak tekrar deneyin.' }
     },180);
   });
 }
 const area=$('[data-office-area]'), cls=$('[data-office-class]');
 if(area && cls) {
   const sync=()=>{for(const opt of cls.options){opt.hidden=opt.disabled=!!(opt.value&&area.value&&opt.dataset.area!==area.value)}
     if(cls.selectedOptions[0]?.disabled)cls.value=''
   };sync();view.on(area,'change',sync)
 }
 const pick=query.get('kayit');
 if(pick && /^\d+$/.test(pick) && $('#dept-st-class') && !$('#create-dept-student [data-form-error]')){
   const select=$('#dept-st-class');
   if([...select.options].some(o=>o.value===pick)){
     select.value=pick; select.dispatchEvent(new Event('change',{bubbles:true}));
     $('[data-open-create="create-dept-student"]')?.click()
   }
 }
 if(query.get('yeni')==='okul'&&!$('dialog[open]')) $('[data-open-create="create-school"]')?.click();
 if(location.hash==='#interviews'){
   const feedback=$('.main-shell > .container > .alert');
   if(feedback&&$('#interviews'))$('#interviews').prepend(feedback);
 }
 const workplace=$('#as-wp');
 if(workplace) for (const link of document.querySelectorAll('[data-suggest-workplace]')){
   view.on(link,'click',e=>{
     if(e.ctrlKey||e.metaKey||e.shiftKey||e.altKey||e.button!==0)return;
     const suggested=link.dataset.suggestWorkplace;
     if(![...workplace.options].some(opt=>opt.value===suggested&&!opt.disabled))return;
     if(workplace.value&&workplace.value!==suggested&&!window.confirm('Formdaki işletme seçiminiz değişecek. Görüşmedeki işletmeyi kullanmak istiyor musunuz?')){e.preventDefault();return}
     workplace.value=suggested;
     workplace.dispatchEvent(new Event('change',{bubbles:true}));
     workplace.focus({preventScroll:true})
   })
 }
 if($('body.screen-student_detail')) {
   const pos=$('.workspace-back');
   if(pos&&view.referrer) {
     const src=new URL(view.referrer,location.href);
     if(src.origin===location.origin&&['/ogrenciler','/merkez'].includes(src.pathname)){
        pos.href=src.pathname+src.search;
        pos.setAttribute('aria-label',src.pathname==='/merkez'?'Genel bakışa dön':'Öğrenci listesine dön');
        if(!view.initial)view.on(pos,'click',e=>{
          if(!e.ctrlKey && !e.metaKey && !e.shiftKey && !e.altKey && e.button===0){e.preventDefault();history.back()}
        });
     }
   }
 }
});

(() => {
 const key='sts.theme',root=document.documentElement;
 function apply(dark) {
  root.dataset.theme=dark?'dark':'light';
  const button=document.getElementById('theme-toggle');
  if(!button)return;
  button.hidden=false;
  button.title=dark?'Açık temaya geç':'Koyu temaya geç';
  button.setAttribute('aria-label',button.title);
 }
 try {apply(localStorage.getItem(key)==='dark')}catch{apply(false)}
 document.addEventListener('DOMContentLoaded',()=>{
  apply(root.dataset.theme==='dark');
  document.getElementById('theme-toggle')?.addEventListener('click',()=>{
   apply(root.dataset.theme!=='dark');
   try{localStorage.setItem(key,root.dataset.theme)}catch{}
  });
 });
 addEventListener('storage',e=>{if(e.key===key)apply(e.newValue==='dark')});
 addEventListener('pageshow',e=>{if(e.persisted)try{apply(localStorage.getItem(key)==='dark')}catch{}});
})();

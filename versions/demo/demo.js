const rows = [['Ada K.','Piksel Yazılım'],['Bora A.',''],['Cem E.','Atlas Bilişim'],['Duru Y.',''],['Ege D.','Kare Teknoloji'],['İpek S.','Piksel Yazılım']];
const tabs = Array.from(document.querySelectorAll('button'));
function show(filter){
 tabs.forEach((t,i)=>t.setAttribute('aria-pressed',String(i===filter)));
 document.querySelector('#list').innerHTML=rows.map(([name,company],i)=>{
 if(filter && filter!==(company?1:2))return '';
 return '<details><summary><b>'+name+'</b><span class="'+(company?'placed':'pending')+'">'+(company||'İşletme aranıyor')+'</span></summary><p>Örnek öğrenci no. '+(101+i)+' · 12-A<br>'+(company?'Yerleşti · Başlangıç 21 Eylül 2026 · Koordinatör atandı.':'Yerleşmedi · İşletme eşleştirmesi bekleniyor.')+'</p></details>'
 }).join('');
}
tabs.forEach((t,i)=>t.onclick=()=>show(i));show(0);

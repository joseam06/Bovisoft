// Presentation paging only: filtering and the encrypted catalog retain all rows.
const printables=new Map();
export function recordPages(body,records,buildRow,{size=50,label='registros',after=body,printAll=false}={}){
    body._boviPagination?.remove();
    for(const [node]of printables)if(!node.isConnected)printables.delete(node);
    const nav=document.createElement('nav');body._boviPagination=nav;nav.dataset.recordPagination='true';nav.setAttribute('aria-label','Paginación de '+label);nav.className='flex flex-wrap items-center justify-between gap-3 mt-4 p-3';
    const status=document.createElement('span');status.setAttribute('role','status');
    const previous=document.createElement('button'),next=document.createElement('button');
    for(const button of [previous,next]){button.type='button';button.className='px-4 py-2 rounded-xl border border-red-700 text-red-800 font-semibold';button.style.minHeight='44px';}
    previous.textContent='Anterior';next.textContent='Siguiente';nav.append(previous,status,next);after.after(nav);
    let filtered=records,page=0;
    function paint(all=false){
        const start=all?0:page*size,fragment=document.createDocumentFragment();for(const row of filtered.slice(start,all?undefined:start+size))fragment.append(buildRow(row));body.replaceChildren(fragment);
        status.textContent=filtered.length?`${start+1}–${Math.min(start+size,filtered.length)} de ${filtered.length} ${label}`:`0 ${label}`;
        previous.disabled=page===0;next.disabled=start+size>=filtered.length;nav.hidden=all||filtered.length<=size;
    }
    if(printAll)printables.set(body,{paint,account:String(document.body.dataset.boviAccount)});
    previous.addEventListener('click',()=>{if(page){page--;paint();}});next.addEventListener('click',()=>{if((page+1)*size<filtered.length){page++;paint();}});
    paint();return rows=>{filtered=rows;page=0;paint();};
}
if(typeof window!=='undefined'){
    for(const [event,all]of [['beforeprint',true],['afterprint',false]])window.addEventListener(event,()=>{for(const [body,entry]of printables)if(body.isConnected&&String(document.body.dataset.boviAccount)===entry.account)entry.paint(all);else printables.delete(body);});
    window.addEventListener('bovi:security',event=>{for(const [body,entry]of printables)if(event.detail?.pendingLogout||String(event.detail?.accountId)!==entry.account)printables.delete(body);});
}

function revealProfileSection(hash=location.hash){
    if(!document.querySelector('.profile-page')||!hash)return;
    let target;try{target=document.querySelector(hash);}catch{return;}
    if(!target)return;
    for(let node=target;node;node=node.parentElement)if(node.tagName==='DETAILS')node.open=true;
}
document.addEventListener('click',event=>{const link=event.target.closest('.profile-page a[href^="#"]');if(link)revealProfileSection(link.getAttribute('href'));});
window.addEventListener('hashchange',()=>revealProfileSection());
window.addEventListener('bovi:profile-ready',()=>revealProfileSection());
revealProfileSection();

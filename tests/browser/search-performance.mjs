import assert from 'node:assert/strict';
import {performance} from 'node:perf_hooks';
import {localDocuments,findDocuments} from '../../resources/js/search-records.js';
for(const volume of [1,25,100,500,2000]){
    const model={fincas:{},animales:{},potreros:{},produccion:{},salud:{},ingresos:{},egresos:{}};
    for(let i=0;i<Math.ceil(volume/100);i++)model.fincas['f'+i]={record_uuid:'f'+i,nombre:'Finca '+i};
    for(let i=1;i<=volume;i++){
        const common={id:i,record_uuid:'a'+i,finca_uuid:'f'+Math.floor((i-1)/100),codigo:'ANI-'+i,nombre:i===1?'Luna':'Animal '+i};model.animales['a'+i]=common;
        for(const module of ['produccion','salud'])model[module]['r'+i]={...common,record_uuid:module+i,animal_uuid:'a'+i};
    }
    const queue=[{module:'animales',record_uuid:'a1',type:'update'}];const start=performance.now(),documents=localDocuments(model,queue),build=performance.now()-start,times=[];
    for(let i=0;i<10;i++){const t=performance.now();const found=findDocuments(documents,'luna');times.push(performance.now()-t);assert.equal(found[0].uuid,'a1');assert.equal(found[0].pending,true);}
    times.sort((a,b)=>a-b);console.log(JSON.stringify({animals:volume,index_ms:+build.toFixed(2),prepared_search_ms:+times[5].toFixed(2),documents:documents.length}));
    model.animales.a1.deleted=true;assert(!localDocuments(model,queue).some(d=>d.key==='animales:a1'));
}

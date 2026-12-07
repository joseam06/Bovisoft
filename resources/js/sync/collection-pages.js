import {recordPages} from './record-pages.js';
export function collectionPages(body,records,buildRow,size=50){
    const table=body.closest('table');table.parentElement.parentElement.querySelector('[data-record-pagination]')?.remove();
    return recordPages(body,records,buildRow,{size,label:'animales',after:table.parentElement});
}

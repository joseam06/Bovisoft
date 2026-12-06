import assert from 'node:assert/strict';
// Load the pure coordinate validator without the browser lifecycle registrations.
import {readFileSync} from 'node:fs';
const source=readFileSync(new URL('../../resources/js/dashboard-map.js',import.meta.url),'utf8');
const start=source.indexOf('export function farmLocation('),end=source.indexOf('\nconst node =',start);
const {farmLocation}=await import('data:text/javascript,'+encodeURIComponent(source.slice(start,end)));
assert.deepEqual(farmLocation({activa:true,latitud:0,longitud:'0'}),[0,0]);
assert.deepEqual(farmLocation({activa:true,latitud:'4.5',longitud:'-74.1'}),[4.5,-74.1]);
for(const [latitud,longitud] of [[null,0],['',0],[' ',0],[false,0],[0,undefined],[91,0],[0,181],['abc',0]])assert.equal(farmLocation({activa:true,latitud,longitud}),null);
assert.equal(farmLocation({activa:false,latitud:4,longitud:-74}),null);
assert.equal(farmLocation({activa:true,deleted:true,latitud:4,longitud:-74}),null);
console.log('PASS: coordenadas válidas, cero, vacías, límites, inactivas y eliminadas.');

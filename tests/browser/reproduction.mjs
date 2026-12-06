import assert from 'node:assert/strict';
import {reproductiveState,projectCalves} from '../../resources/js/reproduction.js';
const events=[{id:1,tipo:'monta',fecha:'2026-01-01',dias_gestacion:283},{id:2,tipo:'diagnostico',fecha:'2026-02-01',resultado:'positivo'}];
assert.equal(reproductiveState(events,'2026-02-10').estado,'gestante');assert.equal(reproductiveState(events,'2026-10-01').estado,'proxima_parto');
assert.throws(()=>reproductiveState([...events,{tipo:'monta',fecha:'2026-03-01'}],'2026-10-01',true));
assert.equal(reproductiveState([...events,{tipo:'parto',fecha:'2026-10-01'}],'2026-10-02',true).estado,'posparto');
assert.equal(reproductiveState([],'2026-10-01').estado,'sin_historial');
const model={animales:{}};projectCalves(model,[{module:'reproduccion',type:'create',data:{animal_uuid:'mother',finca_uuid:'farm',fecha:'2026-10-01',crias:[{record_uuid:'baby',sexo:'hembra'}]}}]);assert.equal(model.animales.baby.madre_uuid,'mother');assert.equal(model.animales.baby.tipo,'ternero');
console.log('PASS transiciones, estimaciones, ausencia de datos y proyección de crías.');

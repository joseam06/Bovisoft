@if(is_array($value))
    @if(count($value))<ul class="space-y-2">@foreach($value as $key=>$item)<li>@if(!is_int($key))<span class="font-semibold">{{ ['record_uuid'=>'Identificador','nombre'=>'Nombre','sexo'=>'Sexo','numero'=>'Número','potrero_uuid'=>'Potrero'][$key]??ucfirst(str_replace('_',' ',$key)) }}:</span> @endif @include('administracion.audit-value',['value'=>$item])</li>@endforeach</ul>@else Sin elementos @endif
@else
    {{ is_bool($value)?($value?'Sí':'No'):($value??'Sin valor') }}
@endif

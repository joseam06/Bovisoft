@php
    $embedded = $embedded ?? false;
    $photoRecord = ($offlineTemplate ?? false) || !isset($animal) ? [] : \App\Services\WorkspaceJournal::serializeMany(collect([$animal]), auth()->user())[0];
@endphp
<section data-animal-photo="{{ json_encode($photoRecord) }}" @if($embedded) data-photo-embedded @endif class="{{ $embedded ? 'mb-8 pb-6 border-b border-red-200' : 'glass-effect rounded-2xl p-6 mb-6' }}" aria-labelledby="animal-photo-heading">
    <div class="flex flex-col sm:flex-row gap-6 items-start">
        <div class="w-full sm:w-48 shrink-0">
            <img data-photo-preview hidden alt="Fotografía del animal" class="w-full h-48 object-contain rounded-xl bg-white">
            <p data-photo-empty class="text-gray-700 py-6">Sin fotografía registrada.</p>
            <button data-photo-full type="button" hidden class="min-h-11 mt-2 font-bold underline text-red-800">Ver fotografía completa</button>
        </div>
        @if($embedded)<div class="min-w-0 flex-1 w-full">@else<form data-animal-photo-form method="POST" action="{{ route('animales.update', $animal->id) }}" class="min-w-0 flex-1 w-full">@endif
            <h2 id="animal-photo-heading" class="text-xl font-bold text-gray-800">Fotografía del animal</h2>
            <p class="text-sm text-gray-700 mt-2">Elige una imagen o utiliza la cámara. Máximo 5 MB; JPEG, PNG, WebP o GIF. Las versiones anteriores se conservan para revisión.</p>
            <div class="flex flex-wrap gap-3 mt-4">
                <label class="min-h-11 inline-flex items-center px-4 py-2 bg-white border border-red-800 text-red-800 rounded-xl font-bold cursor-pointer focus-within:ring-2 focus-within:ring-red-700">Elegir fotografía<input data-photo-input type="file" accept="image/jpeg,image/png,image/webp,image/gif" class="sr-only"></label>
                <label class="min-h-11 inline-flex items-center px-4 py-2 bg-white border border-red-800 text-red-800 rounded-xl font-bold cursor-pointer focus-within:ring-2 focus-within:ring-red-700">Usar cámara<input data-photo-input type="file" accept="image/*" capture="environment" class="sr-only"></label>
            </div>
            <p data-photo-feedback role="status" class="text-sm text-gray-800 mt-3">{{ $embedded ? 'La fotografía se guarda al confirmar el animal.' : 'La fotografía se guarda al confirmar.' }}</p>
            <div class="flex flex-wrap gap-3 mt-3">
                @unless($embedded)<button data-photo-save type="submit" disabled class="min-h-11 px-4 py-2 bg-red-700 text-white font-bold rounded-xl disabled:opacity-60">Guardar fotografía</button>@endunless
                <button data-photo-remove type="button" hidden class="min-h-11 px-4 py-2 text-red-800 font-bold underline">Quitar de la ficha</button>
            </div>
        @if($embedded)</div>@else</form>@endif
    </div>
    <dialog data-photo-dialog class="max-w-full w-full sm:max-w-3xl max-h-full rounded-xl p-4 bg-white text-gray-900 backdrop:bg-black/60">
        <button data-photo-close type="button" class="min-h-11 px-4 py-2 mb-3 text-red-800 font-bold underline">Cerrar fotografía</button>
        <img data-photo-large alt="Fotografía completa del animal" class="w-full max-h-[75vh] object-contain">
    </dialog>
</section>

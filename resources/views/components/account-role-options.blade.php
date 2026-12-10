<fieldset class="space-y-3">
    <legend class="text-sm font-semibold text-white mb-2">Tipo de cuenta</legend>
    <label class="flex items-start gap-3 rounded-xl border border-white/25 p-3 cursor-pointer hover:border-red-400 focus-within:ring-2 focus-within:ring-red-400">
        <input type="radio" name="account_role" value="propietario" required class="mt-1 text-red-600 focus:ring-red-400" @checked(old('account_role') === 'propietario')>
        <span class="min-w-0"><span class="block font-bold text-white">Propietario</span><span class="block text-sm text-white/80">Administra tus fincas y comparte el trabajo con veterinarios.</span></span>
    </label>
    <label class="flex items-start gap-3 rounded-xl border border-white/25 p-3 cursor-pointer hover:border-red-400 focus-within:ring-2 focus-within:ring-red-400">
        <input type="radio" name="account_role" value="veterinario" required class="mt-1 text-red-600 focus:ring-red-400" @checked(old('account_role') === 'veterinario')>
        <span class="min-w-0"><span class="block font-bold text-white">Veterinario</span><span class="block text-sm text-white/80">Trabaja en las fincas cuyos propietarios te inviten. No necesitas crear una finca propia.</span></span>
    </label>
</fieldset>

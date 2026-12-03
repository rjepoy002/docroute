<label class="block text-sm sm:col-span-full">{{ $label }}
    <textarea class="mt-1 w-full rounded-lg border-slate-300" name="evidence" minlength="10" maxlength="1000" required></textarea>
</label>
<label class="block text-sm sm:col-span-full"><input type="checkbox" name="confirm" value="1" required> I verified the evidence and authorize this change.</label>
<div><button class="rounded-lg bg-blue-700 px-4 py-2 text-sm text-white">{{ $button }}</button></div>

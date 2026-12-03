@if(session('success'))<p class="rounded-lg bg-emerald-50 p-3 text-emerald-900" role="status">{{ session('success') }}</p>@endif
@if($errors->any())
    <ul class="rounded-lg bg-red-50 p-3 text-sm text-red-800" role="alert">
        @foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach
    </ul>
@endif

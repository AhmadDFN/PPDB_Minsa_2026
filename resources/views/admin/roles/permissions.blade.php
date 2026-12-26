<x-layouts.admin title="Izin Peran"><div class="max-w-xl bg-white rounded-xl border p-6"><h1 class="text-xl font-bold">Izin: {{ $role->name }}</h1><p class="text-sm text-amber-700 my-4">Perubahan berlaku untuk semua akun dengan peran ini. Izin di luar daftar ini tidak diubah.</p>
    @if ($errors->any())
        <div role="alert" class="mb-4 rounded-lg border border-red-300 bg-red-50 p-3 text-sm text-red-900">
            {{ $errors->first() }}
        </div>
    @endif
    <form method="POST" action="{{ route('admin.roles.permissions.update',$role) }}" onsubmit="return confirm('Simpan perubahan izin untuk semua akun dengan peran ini?')">@csrf @method('PUT')<div class="space-y-3">@foreach($permissions as $permission)<label class="flex gap-3"><input type="checkbox" name="permissions[]" value="{{ $permission->id }}" @checked($role->hasPermissionTo($permission))> <span>{{ $permission->name }}</span></label>@endforeach</div><button class="mt-6 px-4 py-2 rounded-lg bg-primary-600 text-white font-bold">Simpan Izin</button></form></div></x-layouts.admin>

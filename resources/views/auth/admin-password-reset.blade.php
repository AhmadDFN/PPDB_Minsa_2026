<x-layouts.app title="Password Admin">
<div class="max-w-md mx-auto mt-12">
    <x-ui.card class="p-6">
        <h1 class="text-xl font-bold text-text-primary mb-2">Buat Password Admin</h1>
        <p class="text-sm text-text-secondary mb-5">Tetapkan password baru untuk {{ $user->email }}.</p>
        <form method="POST" action="{{ route('admin.password.reset.store') }}" class="space-y-4">
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">
            <input type="hidden" name="email" value="{{ $email }}">
            <div>
                <label class="block text-sm font-semibold text-text-primary mb-1.5">Password baru</label>
                <input type="password" name="password" required minlength="8" class="w-full rounded-lg px-4 py-2.5 text-sm border-ink/10 bg-surface text-text-primary focus:border-primary-600 focus:ring-2 focus:ring-primary-600/30">
            </div>
            <div>
                <label class="block text-sm font-semibold text-text-primary mb-1.5">Konfirmasi password</label>
                <input type="password" name="password_confirmation" required minlength="8" class="w-full rounded-lg px-4 py-2.5 text-sm border-ink/10 bg-surface text-text-primary focus:border-primary-600 focus:ring-2 focus:ring-primary-600/30">
            </div>
            <button class="btn btn-primary w-full">Simpan Password</button>
        </form>
    </x-ui.card>
</div>
</x-layouts.app>

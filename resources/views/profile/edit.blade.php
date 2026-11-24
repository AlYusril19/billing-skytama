<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            {{ __('Profile') }}
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">
            {{-- Data profil dikelola di Gudang (read-only di billing). --}}
            <div class="p-4 sm:p-8 bg-white shadow sm:rounded-lg">
                <div class="max-w-xl">
                    <section>
                        <header>
                            <h2 class="text-lg font-medium text-gray-900">Informasi Profil</h2>
                            <p class="mt-1 text-sm text-gray-600">
                                Data profil dikelola di aplikasi Gudang dan diperbarui otomatis setiap login.
                            </p>
                        </header>

                        <dl class="mt-6 space-y-2 text-sm">
                            <div><dt class="font-medium text-gray-700">Nama</dt><dd>{{ $user->name }}</dd></div>
                            <div><dt class="font-medium text-gray-700">Email</dt><dd>{{ $user->email }}</dd></div>
                            <div><dt class="font-medium text-gray-700">No. HP</dt><dd>{{ $user->nohp ?? '-' }}</dd></div>
                            <div><dt class="font-medium text-gray-700">Role</dt><dd>{{ $user->role ?? '-' }}</dd></div>
                        </dl>
                    </section>
                </div>
            </div>

            <div class="p-4 sm:p-8 bg-white shadow sm:rounded-lg">
                <div class="max-w-xl">
                    @include('profile.partials.update-password-form')
                </div>
            </div>
        </div>
    </div>
</x-app-layout>

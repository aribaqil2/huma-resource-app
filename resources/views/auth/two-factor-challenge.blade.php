<x-guest-layout>
    <div class="mb-4 text-sm text-gray-600 dark:text-gray-400">
        {{ __('Password Anda benar. Masukkan kode 6 digit dari aplikasi authenticator, atau satu recovery code bila Anda kehilangan authenticator.') }}
    </div>

    <form method="POST" action="{{ route('two-factor-challenge.store') }}">
        @csrf

        <div>
            <x-input-label for="code" :value="__('Kode 2FA (6 digit)')" />
            <x-text-input id="code" class="block mt-1 w-full" type="text" name="code"
                inputmode="numeric" autocomplete="one-time-code" maxlength="6" autofocus />
            <x-input-error :messages="$errors->get('code')" class="mt-2" />
        </div>

        <div class="mt-4">
            <x-input-label for="recovery_code" :value="__('Atau recovery code')" />
            <x-text-input id="recovery_code" class="block mt-1 w-full" type="text"
                name="recovery_code" autocomplete="off" placeholder="XXXX-XXXX-XXXX" />
            <x-input-error :messages="$errors->get('recovery_code')" class="mt-2" />
        </div>

        <div class="flex items-center justify-end mt-4">
            <x-primary-button>
                {{ __('Verifikasi') }}
            </x-primary-button>
        </div>
    </form>

    <form method="POST" action="{{ route('two-factor-challenge.destroy') }}" class="mt-4 text-right">
        @csrf
        @method('DELETE')
        <button type="submit" class="underline text-sm text-gray-600 dark:text-gray-400 hover:text-gray-900 dark:hover:text-gray-100 rounded-md focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500 dark:focus:ring-offset-gray-800">
            {{ __('Batal, kembali ke login') }}
        </button>
    </form>
</x-guest-layout>

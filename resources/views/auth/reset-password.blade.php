<x-guest-layout>
    <div class="min-h-screen flex flex-col items-center justify-center bg-gray-100">
        <div class="bg-white p-6 rounded-base shadow-lg w-96 text-center">
            <div class="mb-4">
                <img src="{{ asset('images/logo.png') }}" alt="Naeelah Firm Logo" class="max-w-[40%] h-auto mx-auto">
                <h1 class="text-sm font-bold text-gray-600 mt-1">NAAELAH SALEH & CO</h1>
            </div>

            <h2 class="text-xs font-semibold text-gray-700 mb-4">Choose a new password</h2>

            <form method="POST" action="{{ route('password.store') }}" class="text-left">
                @csrf
                <input type="hidden" name="token" value="{{ $request->route('token') }}">

                <label for="email" class="block text-[11px] text-gray-600 mb-1">Email</label>
                <input id="email" type="email" name="email" value="{{ old('email', $request->email) }}" required autocomplete="username"
                    class="w-full px-3 py-2 mb-1 border border-gray-300 rounded text-xs focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500" />
                <x-input-error :messages="$errors->get('email')" class="mb-2 text-red-500 text-xs" />

                <label for="password" class="block text-[11px] text-gray-600 mb-1 mt-2">New password</label>
                <input id="password" type="password" name="password" required autofocus autocomplete="new-password"
                    class="w-full px-3 py-2 mb-1 border border-gray-300 rounded text-xs focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500" />
                <x-input-error :messages="$errors->get('password')" class="mb-2 text-red-500 text-xs" />

                <label for="password_confirmation" class="block text-[11px] text-gray-600 mb-1 mt-2">Confirm new password</label>
                <input id="password_confirmation" type="password" name="password_confirmation" required autocomplete="new-password"
                    class="w-full px-3 py-2 mb-1 border border-gray-300 rounded text-xs focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500" />
                <x-input-error :messages="$errors->get('password_confirmation')" class="mb-2 text-red-500 text-xs" />

                <button type="submit" class="w-full mt-3 bg-green-500 hover:bg-green-600 text-white py-2 rounded text-xs font-medium transition-colors">
                    Save password
                </button>
            </form>

            <a href="{{ route('login') }}" class="inline-block mt-4 text-[11px] text-blue-600 hover:underline underline-offset-2">Back to login</a>
        </div>
    </div>
</x-guest-layout>

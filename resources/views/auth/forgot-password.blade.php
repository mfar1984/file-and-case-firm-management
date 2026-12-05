<x-guest-layout>
    <div class="min-h-screen flex flex-col items-center justify-center bg-gray-100">
        <div class="bg-white p-6 rounded-base shadow-lg w-96 text-center">
            <div class="mb-4">
                <img src="{{ asset('images/logo.png') }}" alt="Naeelah Firm Logo" class="max-w-[40%] h-auto mx-auto">
                <h1 class="text-sm font-bold text-gray-600 mt-1">NAAELAH SALEH & CO</h1>
            </div>

            <h2 class="text-xs font-semibold text-gray-700 mb-1">Forgot your password?</h2>
            <p class="text-[11px] text-gray-500 mb-4">Enter the email address on your account and we will send you a link to choose a new password.</p>

            @if (session('status'))
                <div class="mb-4 p-2 rounded bg-green-50 border border-green-200 text-[11px] text-green-700 text-left">{{ session('status') }}</div>
            @endif

            <form method="POST" action="{{ route('password.email') }}">
                @csrf
                <div class="relative mb-3">
                    <i class="fas fa-envelope absolute left-3 top-2.5 text-gray-400 text-xs"></i>
                    <input id="email" type="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="email"
                        class="w-full pl-10 pr-3 py-2 border border-gray-300 rounded text-xs focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500"
                        placeholder="Email address" />
                </div>
                <x-input-error :messages="$errors->get('email')" class="-mt-2 mb-3 text-red-500 text-xs text-left" />

                <button type="submit" class="w-full bg-green-500 hover:bg-green-600 text-white py-2 rounded text-xs font-medium transition-colors">
                    Send reset link
                </button>
            </form>

            <a href="{{ route('login') }}" class="inline-block mt-4 text-[11px] text-blue-600 hover:underline underline-offset-2">Back to login</a>
        </div>
    </div>
</x-guest-layout>

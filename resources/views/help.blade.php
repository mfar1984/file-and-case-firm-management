@extends('layouts.app')

@php
    use App\Helpers\PermissionHelper as P;
    $isPortal = \App\Support\ClientPortal::isPortalUser((int) auth()->id());
    $link = fn (string $route, ?string $permission, ...$params) => (! $permission || P::hasPermission($permission)) ? route($route, ...$params) : null;
    $flow = [
        ['icon' => 'person_add', 'title' => 'Klien', 'text' => 'Daftar pelanggan firma sekali sahaja. Semua kes, KYC dan akaun klien dipautkan kepadanya.', 'url' => $link('client.create', 'create-clients'), 'cta' => 'Daftar klien'],
        ['icon' => 'badge', 'title' => 'KYC', 'text' => 'Semak identiti, PEP dan risiko di halaman klien (bahagian KYC) sebelum terima wang.', 'url' => $link('client.index', 'view-clients'), 'cta' => 'Senarai klien'],
        ['icon' => 'create_new_folder', 'title' => 'Buka kes', 'text' => 'Pilih template kes, pilih "We act for" (kami mewakili siapa), pilih klien kita dan taip pihak lawan.', 'url' => $link('case.create', 'create-cases'), 'cta' => 'Kes baru'],
        ['icon' => 'gpp_maybe', 'title' => 'Semak konflik', 'text' => 'Berjalan sendiri dalam borang kes. Merah = semak dahulu sebelum terima kes.', 'url' => null],
        ['icon' => 'checklist', 'title' => 'Workflow', 'text' => 'Senarai langkah bermula sendiri selepas kes disimpan jika ada template yang sepadan, dengan tarikh akhir (SLA) dan dokumen yang perlu dilampirkan.', 'url' => null],
        ['icon' => 'description', 'title' => 'Surat lantikan', 'text' => 'Jana Engagement Letter dari halaman kes. Skop dan fi diambil daripada template kes.', 'url' => null],
        ['icon' => 'account_balance', 'title' => 'Akaun klien', 'text' => 'Wang klien direkod dalam akaun klien (trust), berasingan daripada wang pejabat.', 'url' => $link('client-account.index', 'view-accounting'), 'cta' => 'Akaun klien'],
        ['icon' => 'task_alt', 'title' => 'Tutup fail', 'text' => 'Jana Closing Letter, kemudian tukar status kes kepada Closed. Tempoh simpanan fail dikira sendiri bila kes ditutup.', 'url' => null],
        ['icon' => 'inventory_2', 'title' => 'Arkib', 'text' => 'Kes yang ditutup boleh dicari di Case > Closed Files.', 'url' => $link('case.archive', 'view-cases'), 'cta' => 'Closed Files'],
    ];
@endphp

@section('breadcrumb')
    Bantuan
@endsection

@section('content')
<div class="px-4 md:px-6 pt-4 md:pt-6 pb-6 w-full space-y-6">
    <div class="bg-white rounded shadow-md border border-gray-300">
        <div class="p-4 md:p-6 border-b border-gray-200">
            <div class="flex items-center">
                <span class="material-icons mr-2 text-blue-600">help_outline</span>
                <h1 class="text-lg md:text-xl font-bold text-gray-800">Bantuan</h1>
            </div>
            <p class="text-xs text-gray-500 mt-1 ml-8">
                @if($isPortal)
                    Cara menggunakan portal klien.
                @else
                    Aliran kerja firma, maksud setiap istilah, dan apa yang setiap orang perlu buat.
                @endif
            </p>
        </div>

        @if($isPortal)
        <div class="p-4 md:p-6 space-y-4 text-xs text-gray-700">
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div class="p-4 bg-gray-50 border border-gray-200 rounded-sm">
                    <div class="flex items-center font-semibold text-gray-800 mb-1"><span class="material-icons text-blue-600 text-base mr-2">folder</span>Kes anda</div>
                    <p>Anda hanya nampak kes di mana firma mewakili anda: status, tarikh penting dan dokumen yang dikongsi oleh firma dengan anda.</p>
                </div>
                <div class="p-4 bg-gray-50 border border-gray-200 rounded-sm">
                    <div class="flex items-center font-semibold text-gray-800 mb-1"><span class="material-icons text-blue-600 text-base mr-2">lock</span>Kata laluan</div>
                    <p>Anda menetapkan kata laluan sendiri melalui pautan dalam e-mel. Firma tidak tahu kata laluan anda. Jika terlupa atau pautan sudah tamat tempoh, minta firma menghantar pautan baru.</p>
                </div>
                <div class="p-4 bg-gray-50 border border-gray-200 rounded-sm">
                    <div class="flex items-center font-semibold text-gray-800 mb-1"><span class="material-icons text-blue-600 text-base mr-2">support_agent</span>Perlu bantuan?</div>
                    <p>Jika kes anda tidak kelihatan atau maklumat tidak tepat, hubungi peguam atau kerani yang mengendalikan kes anda.</p>
                </div>
            </div>
        </div>
        @else
        {{-- Flow --}}
        <div class="p-4 md:p-6">
            <h2 class="text-sm font-semibold text-gray-800 mb-3">Aliran kerja satu kes</h2>
            <ol class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-5 gap-3">
                @foreach($flow as $i => $step)
                    <li class="relative p-3 bg-gray-50 border border-gray-200 rounded-sm flex flex-col">
                        <div class="flex items-center mb-1">
                            <span class="w-5 h-5 mr-2 flex items-center justify-center rounded-full bg-blue-600 text-white text-[10px] font-semibold shrink-0">{{ $i + 1 }}</span>
                            <span class="material-icons text-blue-600 text-base mr-1">{{ $step['icon'] }}</span>
                            <span class="text-xs font-semibold text-gray-800">{{ $step['title'] }}</span>
                            @if(! $loop->last)<span class="material-icons text-gray-300 text-base ml-auto hidden xl:inline" aria-hidden="true">arrow_forward</span>@endif
                        </div>
                        <p class="text-[11px] text-gray-600 flex-1">{{ $step['text'] }}</p>
                        @if(! empty($step['url']))
                            <a href="{{ $step['url'] }}" class="mt-2 text-[11px] text-blue-600 hover:underline inline-flex items-center">{{ $step['cta'] }}<span class="material-icons text-xs ml-0.5">chevron_right</span></a>
                        @endif
                    </li>
                @endforeach
            </ol>
        </div>
        @endif
    </div>

    @unless($isPortal)
    {{-- Concepts --}}
    <div class="bg-white rounded shadow-md border border-gray-300">
        <div class="p-4 md:p-6 border-b border-gray-200">
            <div class="flex items-center">
                <span class="material-icons mr-2 text-blue-600">lightbulb</span>
                <h2 class="text-sm font-semibold text-gray-800">Tiga perkara yang selalu keliru</h2>
            </div>
        </div>
        <div class="p-4 md:p-6 grid grid-cols-1 lg:grid-cols-3 gap-4 text-xs text-gray-700">
            <div class="p-4 border border-green-200 bg-green-50 rounded-sm">
                <div class="flex items-center font-semibold text-green-800 mb-2"><span class="material-icons text-base mr-2">verified</span>Klien = pelanggan kita</div>
                <ul class="list-disc ml-5 space-y-1">
                    <li>Didaftar sekali di menu <strong>Case &gt; Client List</strong>, dengan KYC dan akaun klien.</li>
                    <li>Klien tidak dilabel plaintif atau defendan. Itu dipilih pada setiap kes, di <strong>"We act for"</strong>.</li>
                    <li>Satu klien boleh ada banyak kes.</li>
                </ul>
            </div>
            <div class="p-4 border border-red-200 bg-red-50 rounded-sm">
                <div class="flex items-center font-semibold text-red-800 mb-2"><span class="material-icons text-base mr-2">gavel</span>Pihak lawan = diisi dalam kes sahaja</div>
                <ul class="list-disc ml-5 space-y-1">
                    <li>Taip nama (wajib), IC atau No. SSM dalam borang kes. <strong>Jangan</strong> daftar mereka sebagai klien.</li>
                    <li>Semakan konflik memberi amaran <strong>merah</strong> jika pihak lawan itu sebenarnya klien firma, atau jika klien baru kita pernah menjadi pihak lawan dalam kes lain.</li>
                    <li>Sama pihak di sebelah yang sama dalam kes lain hanya ditunjuk sebagai maklumat (kuning).</li>
                </ul>
            </div>
            <div class="p-4 border border-blue-200 bg-blue-50 rounded-sm">
                <div class="flex items-center font-semibold text-blue-800 mb-2"><span class="material-icons text-base mr-2">vpn_key</span>Portal = pilihan</div>
                <ul class="list-disc ml-5 space-y-1">
                    <li>Klien tidak dapat login secara automatik. Beri akses di halaman klien, bahagian <strong>Portal Access</strong> (butang <strong>Give portal access</strong>), atau tanda kotak portal semasa daftar klien. Perlu e-mel yang sah.</li>
                    <li>Klien menerima pautan untuk menetapkan kata laluan sendiri. Tiada kata laluan dipaparkan atau dihantar melalui e-mel.</li>
                    <li>Klien hanya nampak kes di mana dia dipautkan sebagai klien kita, tetapi hanya dokumen yang ditanda <strong>Shared with client</strong>. Tandakan kotak itu semasa muat naik, atau tekan butang kongsi pada senarai dokumen di halaman kes atau File Management. Tetapan ini meliputi semua versi dokumen. Dokumen dalaman, surat yang dijana dan lampiran workflow tidak dikongsi kecuali ditanda. Sekat akses bila-bila masa.</li>
                </ul>
            </div>
        </div>
    </div>

    {{-- By task --}}
    <div class="bg-white rounded shadow-md border border-gray-300">
        <div class="p-4 md:p-6 border-b border-gray-200">
            <div class="flex items-center">
                <span class="material-icons mr-2 text-blue-600">groups</span>
                <h2 class="text-sm font-semibold text-gray-800">Panduan ringkas ikut tugas</h2>
            </div>
            <p class="text-[11px] text-gray-500 mt-1 ml-8">Menu yang anda nampak bergantung pada role anda. Minta pentadbir firma jika anda perlukan akses lain.</p>
        </div>
        <div class="p-4 md:p-6 grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-4 text-xs text-gray-700">
            <div class="p-4 bg-gray-50 border border-gray-200 rounded-sm">
                <div class="font-semibold text-gray-800 mb-2 flex items-center"><span class="material-icons text-base text-purple-600 mr-2">business_center</span>Pengurusan / Rakan kongsi</div>
                <ul class="list-disc ml-5 space-y-1">
                    <li>Semak amaran konflik merah sebelum kes diterima.</li>
                    <li>Tetapkan Global Config, hari bekerja &amp; cuti umum, template kes dan template workflow (Settings &gt; Template).</li>
                    <li>Urus pengguna dan role di Settings.</li>
                </ul>
            </div>
            <div class="p-4 bg-gray-50 border border-gray-200 rounded-sm">
                <div class="font-semibold text-gray-800 mb-2 flex items-center"><span class="material-icons text-base text-blue-600 mr-2">gavel</span>Peguam</div>
                <ul class="list-disc ml-5 space-y-1">
                    <li>Buka kes dari template, pastikan "We act for" betul.</li>
                    <li>Ikut langkah workflow di halaman kes. Tekan <strong>Done</strong> dan lampirkan dokumen bila diminta (contoh: salinan LOD).</li>
                    <li>Guna <strong>Change Workflow</strong> jika template yang dimulakan tidak sesuai.</li>
                </ul>
            </div>
            <div class="p-4 bg-gray-50 border border-gray-200 rounded-sm">
                <div class="font-semibold text-gray-800 mb-2 flex items-center"><span class="material-icons text-base text-orange-500 mr-2">assignment_ind</span>Paralegal / Kerani</div>
                <ul class="list-disc ml-5 space-y-1">
                    <li>Daftar klien baru dan lengkapkan KYC.</li>
                    <li>Muat naik dokumen terus ke langkah workflow, bukan simpan dalam komputer sendiri.</li>
                    <li>Pantau tarikh akhir di Calendar dan lencana "Overdue" pada workflow.</li>
                </ul>
            </div>
            <div class="p-4 bg-gray-50 border border-gray-200 rounded-sm">
                <div class="font-semibold text-gray-800 mb-2 flex items-center"><span class="material-icons text-base text-green-600 mr-2">account_balance_wallet</span>Akaun</div>
                <ul class="list-disc ml-5 space-y-1">
                    <li>Rekod wang klien dalam Akaun Klien; jangan campur dengan wang pejabat.</li>
                    <li>Setiap bulan, buat penyelarasan akaun klien (Accounting &gt; Reconciliation) dan minta Rakan Kongsi menandatanganinya.</li>
                    <li>Keluarkan Quotation, Tax Invoice dan Receipt dari menu Accounting.</li>
                    <li>Semak General Ledger dan laporan bulanan.</li>
                </ul>
            </div>
        </div>
    </div>

    {{-- FAQ --}}
    <div class="bg-white rounded shadow-md border border-gray-300" x-data="{ open: null }">
        <div class="p-4 md:p-6 border-b border-gray-200">
            <div class="flex items-center">
                <span class="material-icons mr-2 text-blue-600">quiz</span>
                <h2 class="text-sm font-semibold text-gray-800">Soalan lazim</h2>
            </div>
        </div>
        @php
            $faq = [
                ['Kenapa pihak lawan tidak boleh dipilih daripada senarai klien?', 'Kerana pihak lawan bukan pelanggan kita. Jika nama itu memang klien firma, semakan konflik akan memberi amaran merah. Itu tanda untuk berhenti dan semak.'],
                ['Workflow tidak bermula selepas kes disimpan. Kenapa?', 'Workflow bermula sendiri jika kes dibuka dari template kes yang ada workflow, atau jika ada satu template workflow yang sepadan dengan seksyen dan "We act for". Jika tiada, atau lebih daripada satu sepadan, pilih template di bahagian Workflow pada halaman kes.'],
                ['Apa maksud "Attachment required" pada langkah workflow?', 'Langkah itu perlukan dokumen (contoh: salinan LOD yang dihantar) sebelum boleh ditanda Done. Fail disimpan dalam sistem dan dipautkan kepada langkah serta kes.'],
                ['Tarikh akhir jatuh pada hujung minggu atau cuti umum?', 'Tarikh akhir yang dikira daripada SLA dialih ke hari bekerja seterusnya. Tarikh yang ditaip sendiri tidak diubah. Hari hujung minggu dan cuti umum firma ditetapkan di Settings > Global Config > Working Days & Public Holidays.'],
                ['Bagaimana menetapkan semula kata laluan staf?', 'Di Settings > User Management, buka pengguna dan tekan Reset Password. Pengguna menerima e-mel dengan pautan untuk memilih kata laluan baru.'],
                ['Bagaimana memberi klien akses portal?', 'Buka halaman klien (Case > Client List), bahagian Portal Access, tekan Give portal access. Atau tanda kotak portal semasa daftar klien. Klien menerima e-mel untuk menetapkan kata laluan. Jika pautan tamat tempoh, tekan Send password link di bahagian yang sama. Jangan cipta akaun klien di User Management.'],
                ['Bagaimana membuat penyelarasan akaun klien bulanan?', 'Daftar akaun bank klien dahulu di Accounting > Bank Accounts. Kemudian di Accounting > Reconciliation, pilih bank dan bulan, dan masukkan baki penyata bank pada hujung bulan. Tanda setiap entri yang sudah muncul dalam penyata berserta tarikhnya. Sistem menyemak dua perkara: baki bank selepas pelarasan sama dengan buku tunai, dan buku tunai sama dengan jumlah baki lejar klien. Bila kedua-duanya seimbang, Rakan Kongsi tekan Sign Off. Selepas itu entri bulan tersebut dikunci dan tidak boleh ditambah atau dibatalkan. Untuk membetulkannya, Rakan Kongsi boleh Reopen penyelarasan terkini dengan sebab.'],
                ['Apa itu baki debit dan baki dorman?', 'Baki debit bermaksud kes itu telah membayar keluar lebih daripada wang yang diterima. Ini tidak dibenarkan, dan penyelarasan tidak boleh ditandatangani selagi ada. Baki dorman ialah wang klien yang masih dipegang tanpa sebarang pergerakan bagi tempoh yang lama. Kedua-duanya dipaparkan di Accounting > Client Ledger Balances.'],
            ];
        @endphp
        <div class="divide-y divide-gray-100">
            @foreach($faq as $i => [$q, $a])
                <div>
                    <button type="button" class="no-override w-full px-4 md:px-6 py-3 flex items-center justify-between text-left text-xs font-medium text-gray-800 hover:bg-gray-50" @click="open = open === {{ $i }} ? null : {{ $i }}" :aria-expanded="open === {{ $i }}">
                        <span>{{ $q }}</span>
                        <span class="material-icons text-gray-400 text-base transition-transform" :class="open === {{ $i }} && 'rotate-180'">expand_more</span>
                    </button>
                    <div class="px-4 md:px-6 pb-3 text-xs text-gray-600" x-show="open === {{ $i }}" x-cloak>{{ $a }}</div>
                </div>
            @endforeach
        </div>
    </div>
    @endunless
</div>
@endsection

@extends('layouts.admin')

@section('title', 'Daftar Pengguna')
@section('page_title', 'Daftar Pengguna')

@section('content')
    <div class="w-full">
        <div class="mb-6 flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <p class="max-w-prose text-[13px] leading-relaxed text-muted">Pantau daftar akun owner dan admin tiap cabang serta reset 2FA admin cabang bila diperlukan.</p>
            </div>
            <x-button variant="primary" :href="route('admin.users.create')" class="min-h-11 w-full sm:w-auto">Tambah akun</x-button>
        </div>

        @if (session('temporary_password'))
            @include('admin.partials.secret-once', [
                'title' => 'Kata sandi sementara untuk '.session('temporary_password')['email'],
                'note' => 'Hanya tampil sekali. Sampaikan langsung kepada pemilik akun.',
                'secret' => session('temporary_password')['password'],
            ])
        @endif

        <form method="GET" action="{{ route('admin.users.index') }}" class="mb-4 flex flex-wrap items-end gap-3 rounded-[5px] border border-line bg-white p-4">
            <div>
                <label for="branch_id" class="mb-1 block text-[13px] font-bold text-ink">Cabang</label>
                <select id="branch_id" name="branch_id" class="rounded-[5px] border border-line bg-white px-3 py-2 text-sm text-ink">
                    <option value="">Semua cabang</option>
                    @foreach ($branches as $branch)
                        <option value="{{ $branch->id }}" @selected($branchId === $branch->id)>{{ $branch->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="min-w-56 flex-1">
                <label for="search" class="mb-1 block text-[13px] font-bold text-ink">Cari nama atau email</label>
                <input type="search" id="search" name="search" value="{{ $search }}" placeholder="Nama atau email..." class="w-full rounded-[5px] border border-line bg-white px-3 py-2 text-sm text-ink">
            </div>
            <div>
                <label for="role" class="mb-1 block text-[13px] font-bold text-ink">Peran</label>
                <select id="role" name="role" class="rounded-[5px] border border-line bg-white px-3 py-2 text-sm text-ink">
                    <option value="">Semua peran</option>
                    <option value="owner" @selected($role === 'owner')>Owner</option>
                    <option value="branch_admin" @selected($role === 'branch_admin')>Admin Cabang</option>
                </select>
            </div>
            <button type="submit" class="inline-flex h-[38px] items-center rounded-[5px] bg-primary px-4 text-[13px] font-bold text-white hover:brightness-95">Tampilkan</button>
            @if ($hasFilter)
                <a href="{{ route('admin.users.index') }}" class="inline-flex h-[38px] items-center px-2 text-[13px] font-bold text-primary underline hover:text-primary-dark">Reset</a>
            @endif
        </form>

        @if ($users->isEmpty())
            <div class="rounded-[5px] border border-dashed border-line bg-white px-6 py-10 text-center">
                @if ($hasFilter)
                    <p class="text-[15px] font-bold text-ink">Tidak ada pengguna yang cocok dengan filter.</p>
                    <p class="mx-auto mt-1 max-w-md text-[13px] leading-relaxed text-muted">Coba filter lain atau <a href="{{ route('admin.users.index') }}" class="font-bold text-primary underline">reset filter</a>.</p>
                @else
                    <p class="text-[15px] font-bold text-ink">Belum ada pengguna.</p>
                    <p class="mx-auto mt-1 max-w-md text-[13px] leading-relaxed text-muted">Buat akun pertama lewat tombol Tambah akun.</p>
                @endif
            </div>
        @else
            <div class="relative overflow-x-auto rounded-[5px] border border-line bg-white">
                <table class="admin-records w-full text-left text-[13px]">
                    <caption class="sr-only">Daftar pengguna Nabe Coffee</caption>
                    <thead>
                        <tr class="border-b border-line text-[11px] uppercase tracking-wider text-muted">
                            <th scope="col" class="px-3 py-2.5 lg:px-4 lg:py-3">Nama</th>
                            <th scope="col" class="px-3 py-2.5 lg:px-4 lg:py-3">Email</th>
                            <th scope="col" class="px-3 py-2.5 lg:px-4 lg:py-3">Peran</th>
                            <th scope="col" class="hidden px-4 py-3 lg:table-cell">Cabang</th>
                            <th scope="col" class="px-3 py-2.5 lg:px-4 lg:py-3">Status</th>
                            <th scope="col" class="px-3 py-2.5 lg:px-4 lg:py-3">2FA</th>
                            <th scope="col" class="px-3 py-2.5 lg:px-4 lg:py-3">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($users as $user)
                            <tr class="border-b border-line/60 last:border-b-0 hover:bg-cream">
                                <th scope="row" class="px-3 py-2.5 font-bold text-ink lg:px-4 lg:py-3">{{ $user->name }}</th>
                                <td class="px-3 py-2.5 text-muted lg:px-4 lg:py-3">{{ $user->email }}</td>
                                <td class="whitespace-nowrap px-3 py-2.5 lg:px-4 lg:py-3">
                                    <span>{{ $user->role->label() }}</span>
                                    <span class="mt-0.5 block text-[11px] text-muted lg:hidden">{{ $user->isOwner() ? 'Semua cabang' : ($user->branch?->name ?? 'Belum ditugaskan') }}</span>
                                </td>
                                <td class="hidden whitespace-nowrap px-4 py-3 lg:table-cell">{{ $user->branch->name ?? '-' }}</td>
                                <td class="whitespace-nowrap px-3 py-2.5 lg:px-4 lg:py-3">
                                    <span class="text-[11px] text-muted lg:hidden">Akun</span>
                                    @if ($user->disabled_at)
                                        <x-badge variant="blush">Nonaktif</x-badge>
                                    @else
                                        <x-badge variant="sage">Aktif</x-badge>
                                    @endif
                                </td>
                                <td class="whitespace-nowrap px-3 py-2.5 lg:px-4 lg:py-3">
                                    <span class="text-[11px] text-muted lg:hidden">2FA</span>
                                    @if ($user->two_factor_confirmed_at)
                                        <x-badge variant="sage">Aktif</x-badge>
                                    @else
                                        <x-badge variant="grey">Belum aktif</x-badge>
                                    @endif
                                </td>
                                <td class="whitespace-nowrap px-3 py-2.5 lg:px-4 lg:py-3">
                                    <a href="{{ route('admin.users.edit', $user) }}" aria-label="Ubah akun {{ $user->name }}" class="mr-2 inline-flex min-h-10 items-center rounded-[5px] border border-line bg-white px-3 text-[12px] font-bold text-primary hover:bg-soft md:h-8 md:min-h-0">Ubah</a>
                                    @if ($user->isBranchAdmin() && $user->two_factor_confirmed_at)
                                        <form method="POST" action="{{ route('admin.users.reset-two-factor', $user) }}" class="inline" data-submit-guard data-confirm="Reset 2FA untuk {{ $user->name }}? Pengguna wajib memindai QR baru saat login berikutnya.">
                                            @csrf
                                            <button type="submit" data-loading-text="Mereset..." class="inline-flex min-h-10 md:min-h-0 md:h-8 items-center rounded-[5px] border border-red/40 bg-blush px-2.5 text-[12px] font-bold text-blush-ink hover:bg-red hover:text-white">
                                                Reset 2FA
                                            </button>
                                        </form>
                                    @elseif ($user->isOwner())
                                        <span class="text-[12px] text-muted">Akun Owner</span>
                                    @else
                                        <span class="text-[12px] text-muted">2FA belum aktif</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="mt-6">{{ $users->links() }}</div>
        @endif
    </div>
@endsection

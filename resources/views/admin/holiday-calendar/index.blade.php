{{-- Calendar Matrix Hari Libur (Admin) --}}
<x-app-layout>
@php
    $now = now();
    $bulanAktif = (int) $now->month;
    $tahunAktif = (int) $now->year;
    $daftarBulan = [
        1 => 'Januari',
        2 => 'Februari',
        3 => 'Maret',
        4 => 'April',
        5 => 'Mei',
        6 => 'Juni',
        7 => 'Juli',
        8 => 'Agustus',
        9 => 'September',
        10 => 'Oktober',
        11 => 'November',
        12 => 'Desember',
    ];
    $daftarHari = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'];
@endphp

    <div
        x-data="calendarMatrix({{ $tahunAktif }}, {{ $bulanAktif }})"
        class="min-h-screen bg-[#f0f2f9] px-4 sm:px-6 lg:px-8 py-8 pb-28">
        <div class="max-w-7xl mx-auto space-y-6">

            {{-- ALERT FALLBACK (jika SweetAlert2 belum dimuat) --}}
            <div
                x-show="flash.message"
                x-cloak
                x-transition
                class="flex items-start justify-between gap-3 rounded-2xl border px-4 py-3 shadow-sm text-sm"
                :class="flash.type === 'success'
                    ? 'bg-emerald-50 border-emerald-200 text-emerald-800'
                    : (flash.type === 'warning'
                        ? 'bg-amber-50 border-amber-200 text-amber-800'
                        : 'bg-rose-50 border-rose-200 text-rose-800')"
                role="alert">
                <div class="flex items-start gap-2.5">
                    <span
                        class="material-symbols-outlined text-[20px] shrink-0 mt-0.5"
                        x-text="flash.type === 'success' ? 'check_circle' : (flash.type === 'warning' ? 'warning' : 'error')"></span>
                    <div>
                        <p class="font-bold" x-text="flash.title"></p>
                        <p class="text-xs mt-0.5" x-text="flash.message"></p>
                    </div>
                </div>
                <button
                    type="button"
                    @click="clearFlash()"
                    aria-label="Tutup pemberitahuan"
                    class="p-1 rounded-lg hover:bg-black/5 transition shrink-0">
                    <span class="material-symbols-outlined text-[18px]">close</span>
                </button>
            </div>

            {{-- KARTU UTAMA --}}
            <div class="bg-white rounded-[2rem] p-6 sm:p-10 shadow-xl shadow-slate-200/50 border border-white">

                {{-- HEADER --}}
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 mb-6">
                    <div>
                        <a
                            href="{{ route('dashboard') }}"
                            class="inline-flex items-center gap-1.5 text-[#1E40AF] font-bold text-xs hover:underline mb-2">
                            &larr; Kembali ke Dashboard
                        </a>
                        <h1 class="text-2xl font-extrabold text-gray-900 tracking-tight">Kalender Hari Libur</h1>
                        <p class="text-sm text-gray-500 mt-1">
                            Pengaturan hari libur bersama karyawan <span class="font-semibold text-gray-700">Office 5</span> dan <span class="font-semibold text-gray-700">Office 6</span>. Karyawan shift tidak terpengaruh.
                        </p>
                    </div>
                    <button
                        type="button"
                        id="btnTambahLibur"
                        @click="openTambah()"
                        class="inline-flex items-center justify-center gap-2 px-5 py-3 rounded-xl text-sm font-bold bg-[#0037b0] text-white hover:bg-[#1d4ed8] shadow-sm transition shrink-0">
                        <span class="material-symbols-outlined text-[20px]">add</span>
                        <span>Tambah Hari Libur</span>
                    </button>
                </div>

                {{-- ERROR LOAD DATA --}}
                <div
                    x-show="pageError"
                    x-cloak
                    class="mb-6 flex flex-col sm:flex-row sm:items-center justify-between gap-3 rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-rose-800 text-sm"
                    role="alert">
                    <div class="flex items-start gap-2.5">
                        <span class="material-symbols-outlined text-[20px] shrink-0 mt-0.5">error</span>
                        <div>
                            <p class="font-bold">Gagal memuat data kalender</p>
                            <p class="text-xs mt-0.5" x-text="pageError"></p>
                        </div>
                    </div>
                    <button
                        type="button"
                        @click="refreshAll()"
                        class="px-4 py-1.5 rounded-xl bg-white border border-rose-200 text-rose-700 text-xs font-bold hover:bg-rose-100 transition shrink-0">
                        Coba Lagi
                    </button>
                </div>

                {{-- TOOLBAR NAVIGASI BULAN & TAHUN --}}
                <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4 border-b border-gray-100 pb-6">
                    <div class="flex flex-wrap items-center gap-2.5">
                        <button
                            type="button"
                            id="btnTahunSebelumnya"
                            @click="prevYear()"
                            title="Tahun Sebelumnya"
                            aria-label="Tahun Sebelumnya"
                            class="inline-flex items-center justify-center w-10 h-10 rounded-xl border border-gray-200 text-gray-700 hover:bg-gray-50 transition">
                            <span class="material-symbols-outlined text-[20px]">chevron_left</span>
                        </button>

                        <select
                            id="selectBulan"
                            x-model.number="bulan"
                            @change="onPeriodChange()"
                            aria-label="Pilih Bulan"
                            class="rounded-xl border border-gray-200 bg-white px-4 py-2 text-sm font-medium text-gray-800 focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none transition">
                            @foreach ($daftarBulan as $n => $nama)
                                <option value="{{ $n }}" {{ $n === $bulanAktif ? 'selected' : '' }}>{{ $nama }}</option>
                            @endforeach
                        </select>

                        <select
                            id="selectTahun"
                            x-model.number="tahun"
                            @change="onPeriodChange()"
                            aria-label="Pilih Tahun"
                            class="rounded-xl border border-gray-200 bg-white px-4 py-2 text-sm font-medium text-gray-800 focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none transition">
                            <template x-for="y in yearOptions" :key="y">
                                <option :value="y" :selected="y === tahun" x-text="y"></option>
                            </template>
                        </select>

                        <button
                            type="button"
                            id="btnTahunBerikutnya"
                            @click="nextYear()"
                            title="Tahun Berikutnya"
                            aria-label="Tahun Berikutnya"
                            class="inline-flex items-center justify-center w-10 h-10 rounded-xl border border-gray-200 text-gray-700 hover:bg-gray-50 transition">
                            <span class="material-symbols-outlined text-[20px]">chevron_right</span>
                        </button>

                        <button
                            type="button"
                            @click="goToday()"
                            class="px-3.5 py-2 rounded-xl border border-gray-200 bg-gray-50 text-xs font-bold text-gray-700 hover:bg-gray-100 transition">
                            Hari Ini
                        </button>
                    </div>

                    {{-- LEGENDA WARNA --}}
                    <div class="flex flex-wrap items-center gap-4 text-xs text-gray-600">
                        <div class="flex items-center gap-1.5">
                            <span class="inline-block w-3 h-3 rounded bg-white ring-2 ring-blue-600"></span>
                            <span>Hari Ini</span>
                        </div>
                        <div class="flex items-center gap-1.5">
                            <span class="inline-block w-3 h-3 rounded bg-rose-100 border border-rose-300"></span>
                            <span>Hari Libur</span>
                        </div>
                        <div class="flex items-center gap-1.5">
                            <span class="inline-block w-3 h-3 rounded bg-gray-100 border border-gray-300"></span>
                            <span>Akhir Pekan</span>
                        </div>
                    </div>
                </div>

                {{-- PETUNJUK SINGKAT --}}
                <div class="mt-4 flex flex-wrap items-center justify-between gap-2 text-xs text-gray-500">
                    <p>
                        Klik tanggal kosong untuk menetapkan hari libur baru, atau klik tanggal bertanda
                        <span class="font-bold text-rose-600">LIBUR</span> untuk mengubah/menghapus.
                    </p>
                    <span
                        x-show="isLoading"
                        x-cloak
                        class="inline-flex items-center gap-1.5 font-medium text-[#1E40AF]">
                        <span class="inline-block w-2 h-2 rounded-full bg-[#1E40AF] animate-pulse"></span>
                        Memuat data...
                    </span>
                </div>

                {{-- MATRIKS KALENDER --}}
                <div class="mt-3 overflow-x-auto rounded-2xl border border-gray-200">
                    <table class="w-full min-w-[640px] border-collapse table-fixed text-center">
                        <thead>
                            <tr class="bg-gray-50 border-b border-gray-200">
                                @foreach ($daftarHari as $index => $hari)
                                    <th class="px-2 py-3 text-xs font-bold uppercase tracking-wider {{ $index === 6 ? 'text-rose-500' : 'text-gray-500' }}">
                                        {{ $hari }}
                                    </th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            <template x-for="week in weeks" :key="week.key">
                                <tr class="border-b border-gray-100 last:border-b-0">
                                    <template x-for="day in week.days" :key="day.key">
                                        <td
                                            @click="handleDayClick(day)"
                                            :title="day.tooltip"
                                            class="p-2 h-24 sm:h-28 align-top border-r border-gray-100 last:border-r-0 relative transition cursor-pointer select-none"
                                            :class="day.css">
                                            <div class="flex flex-col items-center h-full gap-1">
                                                <div class="w-full flex items-center justify-between">
                                                    <span
                                                        class="text-sm font-bold leading-none px-1.5 py-0.5 rounded-full"
                                                        :class="day.labelCss"
                                                        x-text="day.label"></span>
                                                    <span
                                                        x-show="day.isToday"
                                                        class="text-[10px] font-bold text-[#1E40AF] uppercase tracking-tight">Hari Ini</span>
                                                </div>

                                                <template x-if="day.isHoliday">
                                                    <div class="w-full mt-1 flex flex-col items-center gap-1 min-w-0">
                                                        <span class="bg-rose-100 text-rose-700 border border-rose-200 text-[10px] font-bold uppercase tracking-tight px-2 py-0.5 rounded-full">
                                                            LIBUR
                                                        </span>
                                                        <span
                                                            x-text="day.holidayName"
                                                            class="w-full text-[11px] text-rose-700 font-semibold leading-tight line-clamp-2 break-words px-0.5"></span>
                                                    </div>
                                                </template>

                                                <template x-if="!day.isHoliday && day.isWeekend && day.inMonth">
                                                    <span class="mt-auto text-[10px] text-gray-400 font-semibold">
                                                        Akhir Pekan
                                                    </span>
                                                </template>
                                            </div>
                                        </td>
                                    </template>
                                </tr>
                            </template>
                            <template x-if="weeks.length === 0">
                                <tr>
                                    <td colspan="7" class="py-12 text-sm text-gray-400">
                                        Menyiapkan kalender...
                                    </td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>

                {{-- RINGKASAN TAHUNAN --}}
                <div class="mt-6 grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div class="bg-gray-50/70 p-5 rounded-2xl border border-gray-200/80">
                        <div class="text-[11px] font-bold uppercase tracking-wider text-gray-500 mb-1">
                            Total Hari Libur (<span x-text="tahun"></span>)
                        </div>
                        <div class="text-3xl font-extrabold text-rose-600 app-tabular" x-text="summary.total_holidays">0</div>
                        <p class="text-xs text-gray-500 mt-1">Hari libur bersama ditetapkan admin</p>
                    </div>

                    <div class="bg-gray-50/70 p-5 rounded-2xl border border-gray-200/80">
                        <div class="text-[11px] font-bold uppercase tracking-wider text-gray-500 mb-1">
                            Total Hari Kerja Normal
                        </div>
                        <div class="text-3xl font-extrabold text-gray-900 app-tabular" x-text="summary.total_working_days">0</div>
                        <p class="text-xs text-gray-500 mt-1">Senin–Sabtu dikurangi libur (non-Minggu)</p>
                    </div>

                    <div class="bg-gray-50/70 p-5 rounded-2xl border border-gray-200/80">
                        <div class="text-[11px] font-bold uppercase tracking-wider text-gray-500 mb-1">
                            Karyawan Terpengaruh
                        </div>
                        <div class="text-3xl font-extrabold text-[#1E40AF] app-tabular" x-text="summary.affected_employees">0</div>
                        <p class="text-xs text-gray-500 mt-1">Karyawan Office 5 &amp; Office 6</p>
                    </div>
                </div>

                {{-- DAFTAR HARI LIBUR --}}
                <div class="mt-6 bg-white rounded-2xl border border-gray-200 p-5 sm:p-6">
                    <div class="flex flex-wrap items-center justify-between gap-2 mb-4">
                        <h2 class="text-base font-bold text-gray-900 flex items-center gap-2">
                            <span class="material-symbols-outlined text-[20px] text-[#0037b0]">event</span>
                            <span>Daftar Hari Libur Tahun <span x-text="tahun"></span></span>
                        </h2>
                        <span
                            class="inline-flex items-center px-2.5 py-1 rounded-full bg-blue-50 text-[#1E40AF] text-xs font-bold"
                            x-text="summary.holidays.length + ' hari'"></span>
                    </div>

                    <div x-show="summary.holidays.length > 0" class="space-y-3">
                        <template x-for="h in summary.holidays" :key="h.id || h.date">
                            <div
                                class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 p-4 rounded-xl border transition"
                                :class="isInActiveMonth(h.date) ? 'border-rose-200 bg-rose-50/40' : 'border-gray-100 bg-gray-50/60 hover:bg-gray-50'">
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="text-sm font-bold text-gray-900 break-words" x-text="h.name"></span>
                                        <span
                                            x-show="isInActiveMonth(h.date)"
                                            class="px-2 py-0.5 rounded-full bg-rose-100 text-rose-700 text-[10px] font-bold uppercase">
                                            Bulan Ini
                                        </span>
                                        <span
                                            x-show="isSundayDate(h.date)"
                                            class="px-2 py-0.5 rounded-full bg-gray-200 text-gray-700 text-[10px] font-bold uppercase">
                                            Minggu
                                        </span>
                                    </div>
                                    <div class="text-xs text-gray-500 mt-1" x-text="holidayMeta(h)"></div>
                                    <p x-show="h.description" class="text-xs text-gray-700 mt-1.5 break-words" x-text="h.description"></p>
                                </div>
                                <div class="flex items-center gap-2 shrink-0">
                                    <button
                                        type="button"
                                        @click="editHoliday(h.id)"
                                        class="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg border border-blue-200 bg-white text-xs font-bold text-[#0037b0] hover:bg-blue-50 transition">
                                        <span class="material-symbols-outlined text-[16px]">edit</span>
                                        <span>Ubah</span>
                                    </button>
                                    <button
                                        type="button"
                                        @click="hapusHoliday(h.id)"
                                        class="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg border border-rose-200 bg-white text-xs font-bold text-rose-600 hover:bg-rose-50 transition">
                                        <span class="material-symbols-outlined text-[16px]">delete</span>
                                        <span>Hapus</span>
                                    </button>
                                </div>
                            </div>
                        </template>
                    </div>

                    <div
                        x-show="summary.holidays.length === 0 && !isLoading"
                        x-cloak
                        class="text-center py-10 px-4 rounded-xl border border-dashed border-gray-200 bg-gray-50/50">
                        <span class="material-symbols-outlined text-[36px] text-gray-300">event_busy</span>
                        <p class="text-sm font-semibold text-gray-600 mt-2">Belum ada hari libur di tahun <span x-text="tahun"></span></p>
                        <p class="text-xs text-gray-400 mt-1">Klik tombol "Tambah Hari Libur" atau klik langsung tanggal pada kalender.</p>
                    </div>
                </div>
            </div>
        </div>

        {{-- MODAL TAMBAH / UBAH HARI LIBUR --}}
        <x-modal name="holidayForm" :show="false" maxWidth="lg" focusable>
            <div class="flex items-start justify-between gap-4 border-b border-gray-100 px-6 py-4">
                <div class="flex items-start gap-3 min-w-0">
                    <div class="w-10 h-10 rounded-xl bg-blue-50 text-[#0037b0] flex items-center justify-center shrink-0">
                        <span class="material-symbols-outlined text-[22px]" x-text="form.id ? 'edit_calendar' : 'event_available'"></span>
                    </div>
                    <div class="min-w-0">
                        <h3 class="text-lg font-bold text-gray-900 leading-tight" x-text="modalJudul">Tambah Hari Libur</h3>
                        <p class="text-xs text-gray-500 mt-0.5" x-text="form.id ? 'Perbarui informasi tanggal atau keterangan hari libur.' : 'Tetapkan tanggal libur bersama untuk Office 5 dan Office 6.'"></p>
                    </div>
                </div>
                <button
                    type="button"
                    @click="batalHoliday()"
                    aria-label="Tutup modal"
                    class="w-9 h-9 inline-flex items-center justify-center rounded-full border border-gray-200 text-gray-500 hover:bg-gray-100 hover:text-gray-700 transition shrink-0">
                    <span class="material-symbols-outlined text-[20px]">close</span>
                </button>
            </div>

            <form id="formHoliday" @submit.prevent="simpanHoliday()" novalidate>
                <div class="px-6 py-5 space-y-4">
                    {{-- ERROR UMUM FORM --}}
                    <div
                        x-show="formError"
                        x-cloak
                        class="flex items-start gap-2.5 rounded-xl border border-rose-200 bg-rose-50 px-3.5 py-2.5 text-xs text-rose-800"
                        role="alert">
                        <span class="material-symbols-outlined text-[18px] shrink-0 mt-0.5">error</span>
                        <span x-text="formError"></span>
                    </div>

                    {{-- TANGGAL LIBUR --}}
                    <div>
                        <label for="holiday_date" class="block text-xs font-bold text-gray-700 uppercase tracking-wider mb-1.5">
                            Tanggal Libur <span class="text-rose-500">*</span>
                        </label>
                        <input
                            id="holiday_date"
                            type="date"
                            name="date"
                            x-model="form.date"
                            @input="clearFieldError('date')"
                            class="w-full rounded-xl border px-4 py-2.5 text-sm text-gray-900 focus:ring-2 outline-none transition"
                            :class="formErrors.date ? 'border-rose-400 focus:ring-rose-200 focus:border-rose-500' : 'border-gray-200 focus:ring-blue-500 focus:border-blue-500'"
                            required />
                        <p x-show="formErrors.date" x-cloak class="text-xs text-rose-600 font-medium mt-1" x-text="formErrors.date"></p>
                    </div>

                    {{-- NAMA HARI LIBUR --}}
                    <div>
                        <label for="holiday_name" class="block text-xs font-bold text-gray-700 uppercase tracking-wider mb-1.5">
                            Nama Hari Libur <span class="text-rose-500">*</span>
                        </label>
                        <input
                            id="holiday_name"
                            type="text"
                            name="name"
                            maxlength="255"
                            x-model="form.name"
                            @input="clearFieldError('name')"
                            placeholder="Contoh: Hari Raya Natal"
                            class="w-full rounded-xl border px-4 py-2.5 text-sm text-gray-900 focus:ring-2 outline-none transition"
                            :class="formErrors.name ? 'border-rose-400 focus:ring-rose-200 focus:border-rose-500' : 'border-gray-200 focus:ring-blue-500 focus:border-blue-500'"
                            required />
                        <p x-show="formErrors.name" x-cloak class="text-xs text-rose-600 font-medium mt-1" x-text="formErrors.name"></p>
                    </div>

                    {{-- KETERANGAN --}}
                    <div>
                        <label for="holiday_description" class="block text-xs font-bold text-gray-700 uppercase tracking-wider mb-1.5">
                            Keterangan / Alasan <span class="text-gray-400 font-normal normal-case">(opsional)</span>
                        </label>
                        <textarea
                            id="holiday_description"
                            name="description"
                            rows="3"
                            x-model="form.description"
                            @input="clearFieldError('description')"
                            placeholder="Contoh: Libur bersama seluruh karyawan non-shift."
                            class="w-full rounded-xl border px-4 py-2.5 text-sm text-gray-900 focus:ring-2 outline-none transition resize-none"
                            :class="formErrors.description ? 'border-rose-400 focus:ring-rose-200 focus:border-rose-500' : 'border-gray-200 focus:ring-blue-500 focus:border-blue-500'"></textarea>
                        <p x-show="formErrors.description" x-cloak class="text-xs text-rose-600 font-medium mt-1" x-text="formErrors.description"></p>
                    </div>

                    <div class="flex items-start gap-2 rounded-xl bg-blue-50 border border-blue-100 px-3.5 py-2.5 text-xs text-blue-900">
                        <span class="material-symbols-outlined text-[18px] text-[#1E40AF] shrink-0 mt-0.5">info</span>
                        <span>Hari libur ini hanya berlaku bagi karyawan <strong>Office 5</strong> dan <strong>Office 6</strong>. Jadwal karyawan shift tidak berubah.</span>
                    </div>
                </div>

                <div class="flex flex-wrap items-center justify-between gap-3 border-t border-gray-100 bg-gray-50/70 px-6 py-4">
                    <div>
                        <button
                            x-show="form.id"
                            x-cloak
                            type="button"
                            :disabled="isSaving"
                            @click="hapusDariModalEdit()"
                            class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl border border-rose-200 bg-white text-xs font-bold text-rose-600 hover:bg-rose-50 disabled:opacity-50 transition">
                            <span class="material-symbols-outlined text-[16px]">delete</span>
                            <span>Hapus</span>
                        </button>
                    </div>
                    <div class="flex items-center gap-2.5 ml-auto">
                        <button
                            type="button"
                            :disabled="isSaving"
                            @click="batalHoliday()"
                            class="px-5 py-2.5 rounded-xl border border-gray-200 bg-white text-sm font-semibold text-gray-700 hover:bg-gray-50 disabled:opacity-50 transition">
                            Batal
                        </button>
                        <button
                            type="submit"
                            :disabled="isSaving"
                            class="inline-flex items-center gap-2 px-6 py-2.5 rounded-xl bg-[#0037b0] text-white text-sm font-bold hover:bg-[#1d4ed8] disabled:opacity-60 transition">
                            <span x-show="!isSaving" x-text="form.id ? 'Perbarui' : 'Simpan'">Simpan</span>
                            <span x-show="isSaving" x-cloak>Menyimpan...</span>
                        </button>
                    </div>
                </div>
            </form>
        </x-modal>

        {{-- MODAL KONFIRMASI HAPUS --}}
        <x-modal name="holidayHapus" :show="false" maxWidth="md">
            <div class="flex items-start justify-between gap-4 border-b border-gray-100 px-6 py-4">
                <div class="flex items-center gap-3 min-w-0">
                    <div class="w-10 h-10 rounded-xl bg-rose-50 text-rose-600 flex items-center justify-center shrink-0">
                        <span class="material-symbols-outlined text-[22px]">warning</span>
                    </div>
                    <h3 class="text-lg font-bold text-gray-900">Konfirmasi Hapus</h3>
                </div>
                <button
                    type="button"
                    @click="batalHapus()"
                    aria-label="Tutup modal konfirmasi"
                    class="w-9 h-9 inline-flex items-center justify-center rounded-full border border-gray-200 text-gray-500 hover:bg-gray-100 hover:text-gray-700 transition shrink-0">
                    <span class="material-symbols-outlined text-[20px]">close</span>
                </button>
            </div>

            <div class="px-6 py-5 space-y-3">
                <p class="text-sm text-gray-700 leading-relaxed">
                    Yakin ingin menghapus hari libur
                    <strong class="text-gray-900" x-text="hapusNama"></strong>
                    <span x-show="hapusTanggal">
                        pada tanggal <strong class="text-gray-900" x-text="formatTanggal(hapusTanggal)"></strong>
                    </span>?
                </p>
                <div class="flex items-start gap-2 rounded-xl bg-rose-50 border border-rose-100 px-3.5 py-2.5 text-xs text-rose-800">
                    <span class="material-symbols-outlined text-[18px] shrink-0 mt-0.5">info</span>
                    <span>Tanggal ini akan kembali mengikuti jadwal kerja normal karyawan Office 5 dan Office 6.</span>
                </div>
            </div>

            <div class="flex items-center justify-end gap-2.5 border-t border-gray-100 bg-gray-50/70 px-6 py-4">
                <button
                    type="button"
                    :disabled="isDeleting"
                    @click="batalHapus()"
                    class="px-5 py-2.5 rounded-xl border border-gray-200 bg-white text-sm font-semibold text-gray-700 hover:bg-gray-50 disabled:opacity-50 transition">
                    Batal
                </button>
                <button
                    type="button"
                    :disabled="isDeleting"
                    @click="konfirmasiHapus()"
                    class="inline-flex items-center gap-1.5 px-6 py-2.5 rounded-xl bg-rose-600 text-white text-sm font-bold hover:bg-rose-700 disabled:opacity-60 transition">
                    <span x-show="!isDeleting">Ya, Hapus</span>
                    <span x-show="isDeleting" x-cloak>Menghapus...</span>
                </button>
            </div>
        </x-modal>
    </div>

    <script>
        function calendarMatrix(initialYear, initialMonth) {
            const routes = {
                events: @js(route('admin.holiday-calendar.events')),
                summary: @js(route('admin.holiday-calendar.summary')),
                employees: @js(route('admin.holiday-calendar.employees')),
                store: @js(route('admin.holiday-calendar.store')),
                update: @js(route('admin.holiday-calendar.update', '__id__')),
                destroy: @js(route('admin.holiday-calendar.destroy', '__id__')),
            };

            return {
                initialYear,
                initialMonth,
                tahun: initialYear,
                bulan: initialMonth,
                weeks: [],
                eventsByDate: {},
                summary: {
                    total_holidays: 0,
                    total_working_days: 0,
                    affected_employees: 0,
                    holidays: [],
                },
                form: {
                    id: null,
                    date: '',
                    name: '',
                    description: '',
                },
                formErrors: {},
                formError: '',
                pageError: '',
                flash: {
                    type: 'success',
                    title: '',
                    message: '',
                },
                flashTimer: null,
                modalJudul: 'Tambah Hari Libur',
                hapusId: null,
                hapusNama: '',
                hapusTanggal: '',
                isLoading: false,
                isSaving: false,
                isDeleting: false,

                get yearOptions() {
                    const min = Math.min(this.initialYear - 5, this.tahun - 1);
                    const max = Math.max(this.initialYear + 5, this.tahun + 1);
                    const years = [];
                    for (let y = min; y <= max; y++) {
                        years.push(y);
                    }
                    return years;
                },

                init() {
                    this.buildGrid({});
                    this.refreshAll();
                },

                csrfToken() {
                    const meta = document.querySelector('meta[name="csrf-token"]');
                    return meta ? meta.getAttribute('content') || '' : '';
                },

                toIsoDate(d) {
                    const y = d.getFullYear();
                    const m = String(d.getMonth() + 1).padStart(2, '0');
                    const day = String(d.getDate()).padStart(2, '0');
                    return `${y}-${m}-${day}`;
                },

                normalizeDateString(value) {
                    if (!value) return '';
                    return String(value).slice(0, 10);
                },

                hasRealSwal() {
                    return Boolean(
                        window.Swal &&
                        typeof window.Swal.fire === 'function' &&
                        typeof window.Swal.getPopup === 'function'
                    );
                },

                notify(icon, title, text) {
                    if (this.hasRealSwal()) {
                        window.Swal.fire({
                            icon,
                            title,
                            text,
                            confirmButtonText: 'OK',
                            confirmButtonColor: icon === 'error' ? '#e11d48' : '#0037b0',
                        });
                        return;
                    }

                    this.flash = { type: icon, title, message: text };
                    if (this.flashTimer) clearTimeout(this.flashTimer);
                    if (icon === 'success') {
                        this.flashTimer = setTimeout(() => this.clearFlash(), 5000);
                    }
                },

                clearFlash() {
                    if (this.flashTimer) {
                        clearTimeout(this.flashTimer);
                        this.flashTimer = null;
                    }
                    this.flash = { type: 'success', title: '', message: '' };
                },

                clearErrors() {
                    this.formErrors = {};
                    this.formError = '';
                },

                clearFieldError(field) {
                    if (this.formErrors[field]) {
                        delete this.formErrors[field];
                    }
                    this.formError = '';
                },

                extractErrorMessage(status, data, fallback) {
                    if (status === 419) {
                        return 'Sesi telah kedaluwarsa. Silakan muat ulang halaman lalu coba lagi.';
                    }
                    if (status === 403) {
                        return data?.message || 'Anda tidak memiliki hak akses untuk tindakan ini.';
                    }
                    if (data && typeof data.message === 'string' && data.message.trim() !== '') {
                        return data.message;
                    }
                    return fallback;
                },

                async parseJsonSafe(res) {
                    const text = await res.text();
                    if (!text) return {};
                    try {
                        return JSON.parse(text);
                    } catch (e) {
                        return {};
                    }
                },

                async refreshAll() {
                    this.isLoading = true;
                    this.pageError = '';
                    try {
                        await Promise.all([
                            this.loadCalendar(),
                            this.loadSummary(),
                        ]);
                    } finally {
                        this.isLoading = false;
                    }
                },

                buildGrid(hariLiburMap) {
                    const start = new Date(this.tahun, this.bulan - 1, 1);
                    const end = new Date(this.tahun, this.bulan, 0);
                    const today = new Date();
                    today.setHours(0, 0, 0, 0);

                    const firstDay = start.getDay(); // 0=Minggu..6=Sabtu
                    const offset = firstDay === 0 ? 6 : firstDay - 1; // Mulai Senin
                    const gridStart = new Date(start);
                    gridStart.setDate(gridStart.getDate() - offset);

                    const weeks = [];
                    const cursor = new Date(gridStart);
                    let weekIndex = 0;

                    while (cursor <= end || weeks.length < 6) {
                        const days = [];
                        for (let i = 0; i < 7; i++) {
                            const d = new Date(cursor);
                            d.setHours(0, 0, 0, 0);
                            const iso = this.toIsoDate(d);
                            const inMonth = d.getMonth() === (this.bulan - 1);
                            const isWeekend = d.getDay() === 0 || d.getDay() === 6;
                            const isToday = d.getTime() === today.getTime();
                            const h = inMonth ? (hariLiburMap[iso] || null) : null;

                            let css = '';
                            if (!inMonth) {
                                css = 'bg-gray-50/70 hover:bg-gray-100/80 text-gray-400';
                            } else if (h) {
                                css = 'bg-rose-50 hover:bg-rose-100/80';
                            } else if (isWeekend) {
                                css = 'bg-gray-50 hover:bg-gray-100/80';
                            } else {
                                css = 'bg-white hover:bg-blue-50/40';
                            }

                            if (isToday && inMonth) {
                                css += ' ring-2 ring-inset ring-blue-600 z-10';
                            }

                            let labelCss = 'text-gray-800';
                            if (!inMonth) {
                                labelCss = 'text-gray-400 font-medium';
                            } else if (isToday) {
                                labelCss = 'bg-[#0037b0] text-white';
                            } else if (h) {
                                labelCss = 'text-rose-700';
                            } else if (d.getDay() === 0) {
                                labelCss = 'text-rose-500';
                            }

                            let tooltip = this.formatTanggal(iso);
                            if (h) {
                                tooltip += ` — Libur: ${h.name} (klik untuk ubah)`;
                            } else if (inMonth) {
                                tooltip += ' (klik untuk tambah hari libur)';
                            } else {
                                tooltip += ' (klik untuk pindah bulan)';
                            }

                            days.push({
                                key: `${iso}-${i}`,
                                date: iso,
                                year: d.getFullYear(),
                                month: d.getMonth() + 1,
                                label: d.getDate(),
                                isToday,
                                isWeekend,
                                isHoliday: Boolean(h),
                                holiday: h,
                                holidayName: h ? h.name : '',
                                inMonth,
                                css,
                                labelCss,
                                tooltip,
                            });

                            cursor.setDate(cursor.getDate() + 1);
                        }
                        weeks.push({ key: `${this.tahun}-${this.bulan}-w${weekIndex++}`, days });
                    }

                    this.weeks = weeks;
                },

                async loadCalendar() {
                    try {
                        const res = await fetch(`${routes.events}?year=${encodeURIComponent(this.tahun)}&month=${encodeURIComponent(this.bulan)}`, {
                            headers: { 'Accept': 'application/json' },
                        });
                        const data = await this.parseJsonSafe(res);
                        if (!res.ok) {
                            this.pageError = this.extractErrorMessage(res.status, data, 'Gagal memuat data kalender bulan ini.');
                            this.buildGrid({});
                            return;
                        }

                        const map = {};
                        (data.holidays || []).forEach((h) => {
                            const key = this.normalizeDateString(h.date);
                            map[key] = { ...h, date: key };
                        });

                        this.eventsByDate = map;
                        this.buildGrid(map);
                    } catch (e) {
                        console.error(e);
                        this.pageError = 'Tidak dapat terhubung ke server untuk memuat kalender.';
                        this.buildGrid({});
                    }
                },

                async loadSummary() {
                    try {
                        const res = await fetch(`${routes.summary}?year=${encodeURIComponent(this.tahun)}`, {
                            headers: { 'Accept': 'application/json' },
                        });
                        const data = await this.parseJsonSafe(res);
                        if (!res.ok) {
                            this.pageError = this.extractErrorMessage(res.status, data, 'Gagal memuat ringkasan hari libur.');
                            return;
                        }

                        const holidays = (Array.isArray(data.holidays) ? data.holidays : []).map((h) => ({
                            ...h,
                            date: this.normalizeDateString(h.date),
                        }));

                        this.summary = {
                            total_holidays: data.total_holidays ?? holidays.length,
                            total_working_days: data.total_working_days ?? 0,
                            affected_employees: data.affected_employees ?? this.summary.affected_employees ?? 0,
                            holidays,
                        };
                    } catch (e) {
                        console.error(e);
                        this.pageError = 'Tidak dapat terhubung ke server untuk memuat ringkasan.';
                    }
                },

                formatTanggal(iso) {
                    const clean = this.normalizeDateString(iso);
                    if (!clean) return '-';
                    const d = new Date(`${clean}T00:00:00`);
                    if (Number.isNaN(d.getTime())) return clean;
                    return d.toLocaleDateString('id-ID', {
                        weekday: 'long',
                        day: 'numeric',
                        month: 'long',
                        year: 'numeric',
                    });
                },

                holidayMeta(h) {
                    const parts = [this.formatTanggal(h.date)];
                    if (h.created_by) {
                        parts.push(`Ditambahkan oleh ${h.created_by}`);
                    }
                    return parts.join(' • ');
                },

                isInActiveMonth(iso) {
                    const clean = this.normalizeDateString(iso);
                    const prefix = `${this.tahun}-${String(this.bulan).padStart(2, '0')}-`;
                    return clean.startsWith(prefix);
                },

                isSundayDate(iso) {
                    const clean = this.normalizeDateString(iso);
                    if (!clean) return false;
                    const d = new Date(`${clean}T00:00:00`);
                    return !Number.isNaN(d.getTime()) && d.getDay() === 0;
                },

                findHolidayById(id) {
                    if (id === null || id === undefined) return null;
                    const fromSummary = this.summary.holidays.find((x) => Number(x.id) === Number(id));
                    if (fromSummary) return fromSummary;
                    return Object.values(this.eventsByDate).find((x) => Number(x.id) === Number(id)) || null;
                },

                prevYear() {
                    this.tahun = Number(this.tahun) - 1;
                    this.refreshAll();
                },

                nextYear() {
                    this.tahun = Number(this.tahun) + 1;
                    this.refreshAll();
                },

                onPeriodChange() {
                    this.tahun = Number(this.tahun) || this.initialYear;
                    this.bulan = Math.max(1, Math.min(12, Number(this.bulan) || this.initialMonth));
                    this.refreshAll();
                },

                goToday() {
                    this.tahun = this.initialYear;
                    this.bulan = this.initialMonth;
                    this.refreshAll();
                },

                handleDayClick(day) {
                    if (!day.inMonth) {
                        this.tahun = day.year;
                        this.bulan = day.month;
                        this.refreshAll();
                        return;
                    }

                    if (day.isHoliday && day.holiday) {
                        this.openEdit(day.holiday);
                        return;
                    }

                    this.openTambah(day.date);
                },

                openTambah(prefillDate = '') {
                    this.clearErrors();
                    this.form = {
                        id: null,
                        date: this.normalizeDateString(prefillDate),
                        name: '',
                        description: '',
                    };
                    this.modalJudul = 'Tambah Hari Libur';
                    this.bukaModal('holidayForm');
                },

                openEdit(holiday) {
                    this.clearErrors();
                    this.form = {
                        id: holiday.id ?? null,
                        date: this.normalizeDateString(holiday.date),
                        name: holiday.name ?? '',
                        description: holiday.description ?? '',
                    };
                    this.modalJudul = 'Ubah Hari Libur';
                    this.bukaModal('holidayForm');
                },

                editHoliday(id) {
                    const h = this.findHolidayById(id);
                    if (!h) {
                        this.notify('error', 'Data Tidak Ditemukan', 'Data hari libur tidak ditemukan. Silakan muat ulang halaman.');
                        return;
                    }
                    this.openEdit(h);
                },

                validateForm() {
                    const errors = {};
                    if (!this.form.date || !this.form.date.trim()) {
                        errors.date = 'Tanggal libur wajib diisi.';
                    }
                    if (!this.form.name || !this.form.name.trim()) {
                        errors.name = 'Nama hari libur wajib diisi.';
                    } else if (this.form.name.trim().length > 255) {
                        errors.name = 'Nama hari libur maksimal 255 karakter.';
                    }
                    this.formErrors = errors;
                    return Object.keys(errors).length === 0;
                },

                async simpanHoliday() {
                    if (this.isSaving) return;
                    this.clearErrors();

                    if (!this.validateForm()) {
                        this.formError = 'Periksa kembali isian yang ditandai merah.';
                        return;
                    }

                    const isEdit = Boolean(this.form.id);
                    const url = isEdit
                        ? routes.update.replace('__id__', encodeURIComponent(this.form.id))
                        : routes.store;

                    const payload = {
                        date: this.form.date.trim(),
                        name: this.form.name.trim(),
                        description: (this.form.description || '').trim() || null,
                    };

                    this.isSaving = true;
                    try {
                        const res = await fetch(url, {
                            method: isEdit ? 'PUT' : 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': this.csrfToken(),
                                'X-Requested-With': 'XMLHttpRequest',
                            },
                            body: JSON.stringify(payload),
                        });

                        const data = await this.parseJsonSafe(res);

                        if (res.status === 422 && data.errors) {
                            const fieldErrors = {};
                            Object.entries(data.errors).forEach(([field, messages]) => {
                                fieldErrors[field] = Array.isArray(messages) ? messages[0] : String(messages);
                            });
                            this.formErrors = fieldErrors;
                            this.formError = Object.values(fieldErrors)[0] || data.message || 'Data yang dimasukkan tidak valid.';
                            return;
                        }

                        if (!res.ok || data.success === false) {
                            const msg = this.extractErrorMessage(res.status, data, 'Gagal menyimpan hari libur.');
                            this.formError = msg;
                            this.notify('error', 'Gagal Menyimpan', msg);
                            return;
                        }

                        const savedDate = this.normalizeDateString(data.holiday?.date || payload.date);
                        if (savedDate) {
                            const [y, m] = savedDate.split('-').map(Number);
                            if (y && m) {
                                this.tahun = y;
                                this.bulan = m;
                            }
                        }

                        this.tutupModal('holidayForm');
                        await this.refreshAll();
                        this.notify('success', 'Berhasil', data.message || (isEdit ? 'Hari libur berhasil diperbarui.' : 'Hari libur berhasil ditetapkan.'));
                    } catch (e) {
                        console.error(e);
                        const msg = 'Terjadi kesalahan jaringan saat menyimpan data.';
                        this.formError = msg;
                        this.notify('error', 'Kesalahan Jaringan', msg);
                    } finally {
                        this.isSaving = false;
                    }
                },

                hapusDariModalEdit() {
                    if (!this.form.id) return;
                    const id = this.form.id;
                    const nama = this.form.name;
                    const tanggal = this.form.date;
                    this.tutupModal('holidayForm');
                    this.hapusId = id;
                    this.hapusNama = nama;
                    this.hapusTanggal = tanggal;
                    this.bukaModal('holidayHapus');
                },

                hapusHoliday(id) {
                    const h = this.findHolidayById(id);
                    if (!h) {
                        this.notify('error', 'Data Tidak Ditemukan', 'Data hari libur tidak ditemukan. Silakan muat ulang halaman.');
                        return;
                    }
                    this.hapusId = h.id;
                    this.hapusNama = h.name;
                    this.hapusTanggal = this.normalizeDateString(h.date);
                    this.bukaModal('holidayHapus');
                },

                async konfirmasiHapus() {
                    if (this.isDeleting || !this.hapusId) return;

                    this.isDeleting = true;
                    try {
                        const res = await fetch(routes.destroy.replace('__id__', encodeURIComponent(this.hapusId)), {
                            method: 'DELETE',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': this.csrfToken(),
                                'X-Requested-With': 'XMLHttpRequest',
                            },
                        });

                        const data = await this.parseJsonSafe(res);

                        if (!res.ok || data.success === false) {
                            const msg = this.extractErrorMessage(res.status, data, 'Gagal menghapus hari libur.');
                            this.tutupModal('holidayHapus');
                            this.notify('error', 'Gagal Menghapus', msg);
                            return;
                        }

                        this.tutupModal('holidayHapus');
                        this.hapusId = null;
                        this.hapusNama = '';
                        this.hapusTanggal = '';
                        await this.refreshAll();
                        this.notify('success', 'Berhasil', data.message || 'Hari libur berhasil dihapus.');
                    } catch (e) {
                        console.error(e);
                        this.tutupModal('holidayHapus');
                        this.notify('error', 'Kesalahan Jaringan', 'Terjadi kesalahan jaringan saat menghapus data.');
                    } finally {
                        this.isDeleting = false;
                    }
                },

                batalHoliday() {
                    if (this.isSaving) return;
                    this.clearErrors();
                    this.tutupModal('holidayForm');
                },

                batalHapus() {
                    if (this.isDeleting) return;
                    this.tutupModal('holidayHapus');
                },

                bukaModal(name) {
                    window.dispatchEvent(new CustomEvent('open-modal', { detail: name }));
                },

                tutupModal(name) {
                    window.dispatchEvent(new CustomEvent('close-modal', { detail: name }));
                },
            };
        }
    </script>
</x-app-layout>

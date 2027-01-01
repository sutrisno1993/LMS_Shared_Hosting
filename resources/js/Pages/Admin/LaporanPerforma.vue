<template>
  <Head :title="isSimpleMode ? 'Rekap Mengajar & Honor Guru' : 'Laporan Performa Guru & Wali Kelas'" />

  <AppLayout
    :title="isSimpleMode ? 'Rekap Mengajar & Honor Guru' : 'Laporan Performa'"
    :subtitle="isSimpleMode
      ? 'Perbandingan Target vs Realisasi Pertemuan & JP Mengajar Guru beserta Ekspor Excel untuk Rekap Honor'
      : 'Evaluasi Kinerja Kehadiran Guru & Penilaian Wali Kelas'"
  >
    <!-- TOP ACTIONS & FILTER -->
    <div class="flex flex-wrap items-end justify-between gap-4 mb-8">
      <div class="flex flex-wrap items-end gap-3">
        <!-- Semester Toggle -->
        <div>
          <label class="block text-[10px] uppercase font-bold text-slate-500 mb-1">Semester</label>
          <div class="flex bg-[#f1f5f9] border border-slate-200 rounded-xl p-1">
            <button
              @click="selectedSemester = 'GANJIL'; selectedMonth = 'ALL'; applyFilter()"
              class="px-3.5 py-1.5 rounded-lg text-xs font-bold transition-all"
              :class="selectedSemester === 'GANJIL' ? 'bg-indigo-600 text-white shadow' : 'text-slate-600 hover:text-slate-900'"
            >Ganjil (Jul–Des)</button>
            <button
              @click="selectedSemester = 'GENAP'; selectedMonth = 'ALL'; applyFilter()"
              class="px-3.5 py-1.5 rounded-lg text-xs font-bold transition-all"
              :class="selectedSemester === 'GENAP' ? 'bg-indigo-600 text-white shadow' : 'text-slate-600 hover:text-slate-900'"
            >Genap (Jan–Jun)</button>
          </div>
        </div>

        <!-- Bulan Spesifik (Memudahkan Rekap Honor Bulanan) -->
        <div>
          <label class="block text-[10px] uppercase font-bold text-slate-500 mb-1">Filter Bulan</label>
          <select
            v-model="selectedMonth"
            @change="onMonthChange"
            class="bg-[#f1f5f9] border border-slate-200 rounded-xl px-3.5 py-2 text-xs text-slate-900 font-semibold outline-none focus:border-indigo-500"
          >
            <option value="ALL">1 Semester Penuh</option>
            <option v-for="m in monthOptions" :key="m.value" :value="String(m.value)">{{ m.label }}</option>
          </select>
        </div>

        <!-- Tahun -->
        <div>
          <label class="block text-[10px] uppercase font-bold text-slate-500 mb-1">Tahun</label>
          <select
            v-model="selectedYear"
            @change="applyFilter"
            class="bg-[#f1f5f9] border border-slate-200 rounded-xl px-3.5 py-2 text-xs text-slate-900 font-semibold outline-none focus:border-indigo-500"
          >
            <option v-for="y in availableYears" :key="y" :value="y">{{ y }}</option>
          </select>
        </div>

        <!-- Pengali Minggu Efektif (Untuk Kalkulasi Target Periode) -->
        <div v-if="isSimpleMode || activeTab === 'HONOR'">
          <label class="block text-[10px] uppercase font-bold text-emerald-400 mb-1">Minggu Efektif</label>
          <input
            v-model.number="effectiveWeeks"
            @change="applyFilter"
            type="number"
            min="1"
            max="30"
            class="w-24 bg-[#f1f5f9] border border-emerald-500/30 rounded-xl px-3 py-2 text-xs text-slate-900 font-mono font-bold outline-none focus:border-emerald-400"
          />
        </div>
      </div>

      <div class="flex gap-2.5">
        <button
          @click="downloadExcelXlsx"
          class="flex items-center gap-2 bg-emerald-600 hover:bg-emerald-500 border border-emerald-500 px-4 py-2.5 rounded-xl text-xs font-bold text-white transition-all shadow-lg shadow-emerald-500/20"
        >
          <svg class="w-4 h-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75">
            <path stroke-linecap="round" stroke-linejoin="round" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4" />
          </svg>
          {{ activeTab === 'TP_GURU' ? 'Ekspor Excel Pencapaian TP (.xlsx)' : 'Ekspor Excel Honor (.xlsx)' }}
        </button>
      </div>
    </div>

    <!-- TABS -->
    <div class="flex flex-wrap items-center gap-4 border-b border-slate-200 mb-6">
      <button
        @click="activeTab = 'SEMUA'"
        class="px-4 py-3 text-xs sm:text-sm font-bold uppercase tracking-wider border-b-2 transition-colors flex items-center gap-2"
        :class="activeTab === 'SEMUA' ? 'border-indigo-500 text-indigo-400' : 'border-transparent text-slate-500 hover:text-slate-700'"
      >
        <span>👨‍🏫</span> {{ isSimpleMode ? 'Target vs Realisasi Mengajar (JP & Pertemuan)' : 'Performa Absensi Guru' }}
      </button>
      <button
        v-if="!isSimpleMode"
        @click="activeTab = 'HONOR'"
        class="px-4 py-3 text-xs sm:text-sm font-bold uppercase tracking-wider border-b-2 transition-colors flex items-center gap-2"
        :class="activeTab === 'HONOR' ? 'border-emerald-500 text-emerald-400' : 'border-transparent text-slate-500 hover:text-slate-700'"
      >
        <span>💰</span> Target vs Realisasi JP (Honor)
      </button>
      <button
        @click="activeTab = 'TP_GURU'"
        class="px-4 py-3 text-xs sm:text-sm font-bold uppercase tracking-wider border-b-2 transition-colors flex items-center gap-2"
        :class="activeTab === 'TP_GURU' ? 'border-emerald-500 text-emerald-500' : 'border-transparent text-slate-500 hover:text-slate-700'"
      >
        <svg class="w-4 h-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75">
          <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
        </svg>
        Pencapaian TP Guru
      </button>
      <button
        @click="activeTab = 'WALI'"
        class="px-4 py-3 text-xs sm:text-sm font-bold uppercase tracking-wider border-b-2 transition-colors flex items-center gap-2"
        :class="activeTab === 'WALI' ? 'border-indigo-500 text-indigo-400' : 'border-transparent text-slate-500 hover:text-slate-700'"
      >
        <span>⭐</span> Penilaian Wali Kelas
      </button>
      <button
        @click="activeTab = 'SISWA'"
        class="px-4 py-3 text-xs sm:text-sm font-bold uppercase tracking-wider border-b-2 transition-colors flex items-center gap-2"
        :class="activeTab === 'SISWA' ? 'border-indigo-500 text-indigo-400' : 'border-transparent text-slate-500 hover:text-slate-700'"
      >
        <span>👥</span> Keaktivan Siswa (Top Absen)
      </button>
    </div>

    <!-- TABEL MODE SEDERHANA / TARGET VS REALISASI HONOR -->
    <div v-if="(activeTab === 'SEMUA' && isSimpleMode) || activeTab === 'HONOR'" class="bg-[#f1f5f9] border border-slate-200 rounded-2xl overflow-hidden shadow-2xl">
      <div class="px-5 py-3.5 bg-emerald-500/5 border-b border-slate-200 flex flex-wrap items-center justify-between gap-2 text-xs text-slate-700">
        <span>
          Periode: <strong class="text-slate-900">{{ periodLabel }}</strong> • Asumsi <strong class="text-emerald-400">{{ effectiveWeeks }} Minggu Efektif</strong>
        </span>
        <span class="text-slate-600">
          Total Realisasi Seluruh Guru: <strong class="text-emerald-400">{{ totalAllPertemuan }} Pertemuan</strong> (<strong class="text-indigo-300">{{ totalAllJp }} JP</strong>)
        </span>
      </div>

      <div class="overflow-x-auto">
        <table class="w-full text-left">
          <thead>
            <tr class="bg-black/20 border-b border-slate-200">
              <th class="px-4 py-3.5 text-[10px] font-bold text-slate-600 uppercase tracking-wider w-10">No</th>
              <th class="px-4 py-3.5 text-[10px] font-bold text-slate-600 uppercase tracking-wider">Nama Guru</th>
              <th class="px-4 py-3.5 text-[10px] font-bold text-slate-600 uppercase tracking-wider text-center">Target / Mgg</th>
              <th class="px-4 py-3.5 text-[10px] font-bold text-indigo-300 uppercase tracking-wider text-center">Target Periode ({{ effectiveWeeks }} Mgg)</th>
              <th class="px-4 py-3.5 text-[10px] font-bold text-emerald-400 uppercase tracking-wider text-center">Realisasi Pertemuan</th>
              <th class="px-4 py-3.5 text-[10px] font-bold text-emerald-400 uppercase tracking-wider text-center">Realisasi Total JP</th>
              <th class="px-4 py-3.5 text-[10px] font-bold text-slate-600 uppercase tracking-wider text-center">Capaian Target JP</th>
            </tr>
          </thead>
          <tbody>
            <tr v-if="laporanGuru.length === 0">
              <td colspan="7" class="px-5 py-10 text-center text-slate-500">Tidak ada data guru.</td>
            </tr>
            <tr v-for="(row, idx) in laporanGuru" :key="row.id_guru" class="border-b border-slate-200 hover:bg-slate-100 transition-colors">
              <td class="px-4 py-3.5 text-xs text-slate-500">{{ idx + 1 }}</td>
              <td class="px-4 py-3.5">
                <div class="text-sm font-bold text-slate-900">{{ row.nama_guru }}</div>
                <div class="text-[10px] text-slate-600 truncate max-w-xs" :title="row.kelas_mapel">
                  Kode: {{ row.kode_guru || '-' }} • {{ row.kelas_mapel }}
                </div>
              </td>
              <td class="px-4 py-3.5 text-center text-xs text-slate-700 font-mono">
                {{ row.target_pertemuan_mingguan }}x / <strong>{{ row.target_jp_mingguan }} JP</strong>
              </td>
              <td class="px-4 py-3.5 text-center text-xs text-indigo-300 font-mono">
                {{ row.target_pertemuan_periode }}x / <strong>{{ row.target_jp_periode }} JP</strong>
              </td>
              <td class="px-4 py-3.5 text-center">
                <div class="text-sm font-black text-slate-900 font-mono">{{ row.realisasi_pertemuan }}x</div>
                <div v-if="row.pertemuan_inval > 0" class="text-[10px] text-amber-300 font-semibold">
                  ({{ row.pertemuan_utama }} utama + {{ row.pertemuan_inval }} inval)
                </div>
              </td>
              <td class="px-4 py-3.5 text-center">
                <span class="px-3 py-1 rounded-lg bg-emerald-500/15 border border-emerald-500/30 text-emerald-300 font-mono text-sm font-black">
                  {{ row.realisasi_jp }} JP
                </span>
                <div v-if="row.jp_inval > 0" class="text-[10px] text-amber-300 mt-0.5">
                  Termasuk {{ row.jp_inval }} JP inval
                </div>
              </td>
              <td class="px-4 py-3.5">
                <div class="flex items-center justify-center gap-2.5">
                  <div class="w-24 h-2 rounded-full bg-black/40 border border-slate-200 overflow-hidden">
                    <div class="h-full" :class="getScoreColor(Math.min(100, row.capaian_jp_pct))" :style="`width: ${Math.min(100, row.capaian_jp_pct)}%`"></div>
                  </div>
                  <span class="text-xs font-black font-mono" :class="getTextColor(row.capaian_jp_pct)">
                    {{ row.capaian_jp_pct }}%
                  </span>
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    <!-- TABEL MODE PRO: ABSENSI BERJALAN GURU -->
    <div v-if="activeTab === 'SEMUA' && !isSimpleMode" class="bg-[#f1f5f9] border border-slate-200 rounded-2xl overflow-hidden shadow-2xl">
      <table class="w-full">
        <thead>
          <tr class="bg-black/20 border-b border-slate-200">
            <th class="text-left px-5 py-4 text-xs font-bold text-slate-600 uppercase tracking-widest w-12">No</th>
            <th class="text-left px-5 py-4 text-xs font-bold text-slate-600 uppercase tracking-widest">Nama Guru</th>
            <th class="text-center px-5 py-4 text-xs font-bold text-slate-600 uppercase tracking-widest">Total Sesi</th>
            <th class="text-center px-5 py-4 text-xs font-bold text-green-400 uppercase tracking-widest">Hadir</th>
            <th class="text-center px-5 py-4 text-xs font-bold text-yellow-400 uppercase tracking-widest">Telat</th>
            <th class="text-center px-5 py-4 text-xs font-bold text-red-400 uppercase tracking-widest">Alpa</th>
            <th class="text-center px-5 py-4 text-xs font-bold text-slate-600 uppercase tracking-widest">Skor Kehadiran</th>
          </tr>
        </thead>
        <tbody>
          <tr v-if="laporanGuru.length === 0">
            <td colspan="7" class="px-5 py-10 text-center text-slate-500">Tidak ada data yang ditemukan untuk filter ini.</td>
          </tr>
          <tr v-for="(row, idx) in laporanGuru" :key="row.id_guru" class="border-b border-slate-200 hover:bg-slate-100 transition-colors group">
            <td class="px-5 py-4 text-sm text-slate-500">{{ idx + 1 }}</td>
            <td class="px-5 py-4 text-sm font-semibold text-slate-900 group-hover:text-indigo-400 transition-colors">{{ row.nama_guru }}</td>
            <td class="px-5 py-4 text-sm text-slate-600 text-center">{{ row.total_sesi }}</td>
            <td class="px-5 py-4 text-sm font-bold text-green-400 text-center">{{ row.hadir }}</td>
            <td class="px-5 py-4 text-sm font-bold text-yellow-400 text-center">{{ row.terlambat }}</td>
            <td class="px-5 py-4 text-sm font-bold text-red-400 text-center">{{ row.alpa }}</td>
            <td class="px-5 py-4">
              <div class="flex items-center justify-center gap-3">
                <div class="w-24 h-2 rounded-full bg-black/40 border border-slate-200 overflow-hidden">
                  <div class="h-full" :class="getScoreColor(row.persentase)" :style="`width: ${row.persentase}%`"></div>
                </div>
                <span class="text-xs font-black" :class="getTextColor(row.persentase)">{{ row.persentase }}%</span>
              </div>
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <!-- DATA GRID WALI KELAS -->
    <div v-if="activeTab === 'WALI'" class="bg-[#f1f5f9] border border-slate-200 rounded-2xl overflow-hidden shadow-2xl">
      <table class="w-full">
        <thead>
          <tr class="bg-black/20 border-b border-slate-200">
            <th class="text-left px-5 py-4 text-xs font-bold text-slate-600 uppercase tracking-widest w-12">No</th>
            <th class="text-left px-5 py-4 text-xs font-bold text-slate-600 uppercase tracking-widest">Nama Guru (Wali Kelas)</th>
            <th class="text-left px-5 py-4 text-xs font-bold text-indigo-400 uppercase tracking-widest">Kelas Wali</th>
            <th class="text-center px-5 py-4 text-xs font-bold text-slate-600 uppercase tracking-widest">Total Responden Siswa</th>
            <th class="text-center px-5 py-4 text-xs font-bold text-yellow-400 uppercase tracking-widest">Skor Kuesioner (1-5)</th>
            <th class="text-center px-5 py-4 text-xs font-bold text-slate-600 uppercase tracking-widest">Kepuasan Kelas</th>
          </tr>
        </thead>
        <tbody>
          <tr v-if="laporanWaliKelas.length === 0">
            <td colspan="6" class="px-5 py-10 text-center text-slate-500">Belum ada data kuesioner wali kelas untuk periode ini.</td>
          </tr>
          <tr v-for="(row, idx) in laporanWaliKelas" :key="row.id_guru" class="border-b border-slate-200 hover:bg-slate-100 transition-colors group">
            <td class="px-5 py-4 text-sm text-slate-500">{{ idx + 1 }}</td>
            <td class="px-5 py-4 text-sm font-semibold text-slate-900 group-hover:text-indigo-400 transition-colors">{{ row.nama_guru }}</td>
            <td class="px-5 py-4">
              <span class="bg-indigo-500/20 text-indigo-300 border border-indigo-500/30 px-3 py-1 rounded text-xs font-bold tracking-widest uppercase">
                {{ row.kelas_wali }}
              </span>
            </td>
            <td class="px-5 py-4 text-sm text-slate-600 text-center">{{ row.total_respon }} Siswa</td>
            <td class="px-5 py-4 text-sm font-black text-yellow-400 text-center">⭐ {{ row.skor_kuesioner }}</td>
            <td class="px-5 py-4">
              <div class="flex items-center justify-center gap-3">
                <div class="w-24 h-2 rounded-full bg-black/40 border border-slate-200 overflow-hidden">
                  <div class="h-full" :class="getScoreColor(row.persentase)" :style="`width: ${row.persentase}%`"></div>
                </div>
                <span class="text-xs font-black" :class="getTextColor(row.persentase)">{{ row.persentase }}%</span>
              </div>
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <!-- DATA GRID KEAKTIVAN SISWA -->
    <div v-if="activeTab === 'SISWA'" class="bg-[#f1f5f9] border border-slate-200 rounded-2xl overflow-hidden shadow-2xl">
      <table class="w-full">
        <thead>
          <tr class="bg-black/20 border-b border-slate-200">
            <th class="text-left px-5 py-4 text-xs font-bold text-slate-600 uppercase tracking-widest w-12">No</th>
            <th class="text-left px-5 py-4 text-xs font-bold text-slate-600 uppercase tracking-widest">Nama Siswa</th>
            <th class="text-left px-5 py-4 text-xs font-bold text-indigo-400 uppercase tracking-widest">Kelas</th>
            <th class="text-center px-5 py-4 text-xs font-bold text-yellow-500 uppercase tracking-widest">Sakit</th>
            <th class="text-center px-5 py-4 text-xs font-bold text-blue-400 uppercase tracking-widest">Izin</th>
            <th class="text-center px-5 py-4 text-xs font-bold text-red-400 uppercase tracking-widest">Alpa</th>
            <th class="text-center px-5 py-4 text-xs font-bold text-slate-900 uppercase tracking-widest bg-slate-100">Total Absen</th>
          </tr>
        </thead>
        <tbody>
          <tr v-if="laporanSiswa.length === 0">
            <td colspan="7" class="px-5 py-10 text-center text-slate-500">Tidak ada data absensi siswa yang terekam pada periode ini.</td>
          </tr>
          <tr v-for="(row, idx) in laporanSiswa" :key="row.id_siswa" class="border-b border-slate-200 hover:bg-slate-100 transition-colors group">
            <td class="px-5 py-4 text-sm text-slate-500">{{ idx + 1 }}</td>
            <td class="px-5 py-4">
              <div class="text-sm font-semibold text-slate-900 group-hover:text-indigo-400 transition-colors">{{ row.nama_siswa }}</div>
              <div class="text-[10px] text-slate-500">{{ row.nis }}</div>
            </td>
            <td class="px-5 py-4">
              <span class="bg-indigo-500/20 text-indigo-300 border border-indigo-500/30 px-3 py-1 rounded text-xs font-bold tracking-widest uppercase">
                {{ row.kelas }}
              </span>
            </td>
            <td class="px-5 py-4 text-sm text-yellow-500 text-center font-bold">{{ row.sakit }}</td>
            <td class="px-5 py-4 text-sm text-blue-400 text-center font-bold">{{ row.izin }}</td>
            <td class="px-5 py-4 text-sm text-red-400 text-center font-bold">{{ row.alpa }}</td>
            <td class="px-5 py-4 text-sm text-slate-900 text-center font-black bg-slate-100">{{ row.total_tidak_hadir }}</td>
          </tr>
        </tbody>
      </table>
    </div>

    <!-- PENCAPAIAN TP & EVALUASI KINERJA GURU -->
    <div v-if="activeTab === 'TP_GURU'" class="space-y-4">
      <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 tabular-nums">
        <div class="rounded-2xl border border-slate-200 bg-[#f1f5f9] p-4">
          <div class="text-xs font-semibold text-slate-500">Guru Dengan Target TP</div>
          <div class="mt-1 text-2xl font-bold text-slate-900">{{ tpSummaryStats.teachersWithTargets }} <span class="text-xs font-normal text-slate-500">/ {{ tpSummaryStats.totalTeachers }} Guru</span></div>
          <div class="mt-1 text-[11px] text-slate-500">Tahun Ajaran {{ academicYear || '-' }} ({{ selectedSemester }})</div>
        </div>
        <div class="rounded-2xl border border-slate-200 bg-[#f1f5f9] p-4">
          <div class="text-xs font-semibold text-slate-500">Rata-rata Ketuntasan TP</div>
          <div class="mt-1 text-2xl font-bold text-emerald-600">{{ tpSummaryStats.avgCompletionPct }}%</div>
          <div class="mt-1 text-[11px] text-slate-500">Syarat tuntas: Materi + KBM + Nilai</div>
        </div>
        <div class="rounded-2xl border border-slate-200 bg-[#f1f5f9] p-4">
          <div class="text-xs font-semibold text-slate-500">Predikat Baik / Sangat Baik</div>
          <div class="mt-1 text-2xl font-bold text-indigo-600">{{ tpSummaryStats.highPerformers }}</div>
          <div class="mt-1 text-[11px] text-slate-500">Capaian tuntas minimal 65%</div>
        </div>
        <div class="rounded-2xl border border-slate-200 bg-[#f1f5f9] p-4">
          <div class="text-xs font-semibold text-slate-500">Perlu Pembinaan</div>
          <div class="mt-1 text-2xl font-bold text-amber-600">{{ tpSummaryStats.needsAttention }}</div>
          <div class="mt-1 text-[11px] text-slate-500">Capaian tuntas di bawah 40%</div>
        </div>
      </div>

      <div class="bg-[#f1f5f9] border border-slate-200 rounded-2xl overflow-hidden shadow-2xl">
        <div class="px-5 py-3.5 border-b border-slate-200 flex flex-wrap items-center justify-between gap-3">
          <div class="text-xs text-slate-600">
            Penilaian ketuntasan setiap TP per kelas: <strong class="text-slate-900">1+ Materi</strong>, <strong class="text-slate-900">1+ Pertemuan KBM</strong>, dan <strong class="text-slate-900">1+ Penilaian Siswa</strong>.
          </div>
          <input
            v-model="searchTpGuru"
            type="text"
            placeholder="Cari nama / kode guru..."
            class="bg-[#ffffff] border border-slate-200 rounded-lg px-3 py-1.5 text-xs text-slate-900 placeholder-slate-400 outline-none focus:border-indigo-500 w-56"
          />
        </div>

        <div class="overflow-x-auto">
          <table class="w-full tabular-nums">
            <thead>
              <tr class="bg-black/20 border-b border-slate-200">
                <th class="text-left px-4 py-3.5 text-xs font-bold text-slate-600 uppercase tracking-wider w-10">No</th>
                <th class="text-left px-4 py-3.5 text-xs font-bold text-slate-600 uppercase tracking-wider">Nama Guru</th>
                <th class="text-center px-3 py-3.5 text-xs font-bold text-slate-600 uppercase tracking-wider">Target TP×Kelas</th>
                <th class="text-center px-3 py-3.5 text-xs font-bold text-slate-600 uppercase tracking-wider">Materi</th>
                <th class="text-center px-3 py-3.5 text-xs font-bold text-slate-600 uppercase tracking-wider">Pertemuan</th>
                <th class="text-center px-3 py-3.5 text-xs font-bold text-slate-600 uppercase tracking-wider">Penilaian</th>
                <th class="text-center px-3 py-3.5 text-xs font-bold text-emerald-600 uppercase tracking-wider">Tuntas 3/3</th>
                <th class="text-center px-4 py-3.5 text-xs font-bold text-slate-600 uppercase tracking-wider">Progres</th>
                <th class="text-center px-4 py-3.5 text-xs font-bold text-slate-600 uppercase tracking-wider">Predikat</th>
                <th class="text-right px-4 py-3.5 text-xs font-bold text-slate-600 uppercase tracking-wider">Rincian</th>
              </tr>
            </thead>
            <tbody>
              <tr v-if="filteredTpProgressReport.length === 0">
                <td colspan="10" class="px-5 py-10 text-center text-slate-500 text-xs">Tidak ada data guru untuk periode yang dipilih.</td>
              </tr>
              <template v-for="(row, idx) in filteredTpProgressReport" :key="row.id_guru">
                <tr class="border-b border-slate-200 hover:bg-slate-100/80 transition-colors">
                  <td class="px-4 py-3.5 text-xs text-slate-500">{{ idx + 1 }}</td>
                  <td class="px-4 py-3.5">
                    <div class="text-sm font-semibold text-slate-900">{{ row.nama_guru }}</div>
                    <div class="text-[11px] text-slate-500">{{ row.kode_guru || '-' }} • {{ row.total_kelas_mapel }} Kelas·Mapel</div>
                  </td>
                  <td class="px-3 py-3.5 text-center text-sm font-bold text-slate-900">{{ row.total_tp_target }}</td>
                  <td class="px-3 py-3.5 text-center text-xs font-semibold text-slate-700">{{ row.materi_done }}/{{ row.total_tp_target }}</td>
                  <td class="px-3 py-3.5 text-center text-xs font-semibold text-slate-700">{{ row.pertemuan_done }}/{{ row.total_tp_target }}</td>
                  <td class="px-3 py-3.5 text-center text-xs font-semibold text-slate-700">{{ row.penilaian_done }}/{{ row.total_tp_target }}</td>
                  <td class="px-3 py-3.5 text-center text-sm font-bold text-emerald-600">{{ row.tp_tuntas }}</td>
                  <td class="px-4 py-3.5">
                    <div class="flex flex-col items-center gap-1">
                      <div class="flex items-center gap-2">
                        <div class="w-20 h-2 rounded-full bg-slate-200 border border-slate-300/60 overflow-hidden">
                          <div class="h-full" :class="getScoreColor(row.progress_pct)" :style="`width: ${Math.min(100, row.progress_pct)}%`"></div>
                        </div>
                        <span class="text-xs font-bold text-slate-900">{{ row.progress_pct }}%</span>
                      </div>
                      <span class="text-[10px] text-slate-500">Skor syarat: {{ row.criteria_score_pct }}%</span>
                    </div>
                  </td>
                  <td class="px-4 py-3.5 text-center">
                    <span
                      class="inline-flex px-2.5 py-0.5 rounded-md text-[11px] font-bold border"
                      :class="getTpPredicateClass(row.predikat)"
                    >
                      {{ row.predikat }}
                    </span>
                  </td>
                  <td class="px-4 py-3.5 text-right">
                    <button
                      v-if="row.details && row.details.length"
                      type="button"
                      @click="toggleExpandTpGuru(row.id_guru)"
                      class="px-2.5 py-1 rounded-lg text-[11px] font-semibold border border-slate-300 text-slate-700 hover:bg-slate-200 cursor-pointer"
                    >
                      {{ expandedTpGuruIds[row.id_guru] ? 'Tutup' : 'Detail' }}
                    </button>
                  </td>
                </tr>
                <tr v-if="expandedTpGuruIds[row.id_guru]" class="bg-slate-100/60 border-b border-slate-200">
                  <td colspan="10" class="px-5 py-3">
                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-2.5">
                      <div
                        v-for="det in row.details"
                        :key="`${row.id_guru}-${det.id_kelas}-${det.id_mapel}`"
                        class="rounded-xl border border-slate-200 bg-[#ffffff] p-3 text-xs space-y-1.5"
                      >
                        <div class="flex items-center justify-between gap-2">
                          <span class="font-bold text-slate-900">{{ det.nama_kelas }} — {{ det.nama_mapel }}</span>
                          <span class="font-bold text-emerald-600">{{ det.progress_pct }}%</span>
                        </div>
                        <div class="flex flex-wrap gap-x-3 gap-y-1 text-[11px] text-slate-600">
                          <span>Tuntas: <strong>{{ det.tp_tuntas }}/{{ det.total_tp }}</strong></span>
                          <span>Materi: <strong>{{ det.materi_done }}</strong></span>
                          <span>KBM: <strong>{{ det.pertemuan_done }}</strong></span>
                          <span>Nilai: <strong>{{ det.penilaian_done }}</strong></span>
                        </div>
                      </div>
                    </div>
                  </td>
                </tr>
              </template>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </AppLayout>
</template>

<script setup>
import { ref, computed } from 'vue';
import { Head, router, usePage } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import * as XLSX from 'xlsx';

const props = defineProps({
  laporanGuru: Array,
  laporanWaliKelas: Array,
  laporanSiswa: Array,
  tpProgressReport: { type: Array, default: () => [] },
  academicYear: { type: String, default: '' },
  selectedSemester: String,
  selectedYear: [String, Number],
  selectedMonth: { type: [String, Number], default: 'ALL' },
  mingguEfektif: { type: Number, default: 18 },
  operationMode: String,
});

const searchTpGuru = ref('');
const expandedTpGuruIds = ref({});

const toggleExpandTpGuru = (idGuru) => {
  expandedTpGuruIds.value[idGuru] = !expandedTpGuruIds.value[idGuru];
};

const filteredTpProgressReport = computed(() => {
  const q = searchTpGuru.value.trim().toLowerCase();
  const list = props.tpProgressReport || [];
  if (!q) return list;
  return list.filter(r =>
    (r.nama_guru || '').toLowerCase().includes(q)
    || (r.kode_guru || '').toLowerCase().includes(q)
    || (r.predikat || '').toLowerCase().includes(q)
  );
});

const tpSummaryStats = computed(() => {
  const list = props.tpProgressReport || [];
  const withTargets = list.filter(r => (r.total_tp_target || 0) > 0);
  const avg = withTargets.length
    ? (withTargets.reduce((acc, r) => acc + (Number(r.progress_pct) || 0), 0) / withTargets.length).toFixed(1)
    : '0.0';
  return {
    totalTeachers: list.length,
    teachersWithTargets: withTargets.length,
    avgCompletionPct: avg,
    highPerformers: withTargets.filter(r => Number(r.progress_pct) >= 65).length,
    needsAttention: withTargets.filter(r => Number(r.progress_pct) < 40).length,
  };
});

const getTpPredicateClass = (predikat) => {
  if (predikat === 'Sangat Baik') return 'bg-emerald-500/15 text-emerald-700 border-emerald-500/30';
  if (predikat === 'Baik') return 'bg-indigo-500/15 text-indigo-700 border-indigo-500/30';
  if (predikat === 'Cukup') return 'bg-amber-500/15 text-amber-700 border-amber-500/30';
  if (predikat === 'Perlu Pembinaan') return 'bg-rose-500/15 text-rose-700 border-rose-500/30';
  return 'bg-slate-200 text-slate-600 border-slate-300';
};

const page = usePage();
const isSimpleMode = computed(() => (props.operationMode || page.props.app?.settings?.operation_mode) === 'SIMPLE');

const currentYear = new Date().getFullYear();
const availableYears = [currentYear - 1, currentYear, currentYear + 1];

const selectedSemester = ref(props.selectedSemester || 'GANJIL');
const selectedYear = ref(parseInt(props.selectedYear) || currentYear);
const selectedMonth = ref(String(props.selectedMonth || 'ALL'));
const effectiveWeeks = ref(props.mingguEfektif || (selectedMonth.value === 'ALL' ? 18 : 4));
const activeTab = ref('SEMUA');

const monthNames = [
  { value: 1, label: 'Januari' },
  { value: 2, label: 'Februari' },
  { value: 3, label: 'Maret' },
  { value: 4, label: 'April' },
  { value: 5, label: 'Mei' },
  { value: 6, label: 'Juni' },
  { value: 7, label: 'Juli' },
  { value: 8, label: 'Agustus' },
  { value: 9, label: 'September' },
  { value: 10, label: 'Oktober' },
  { value: 11, label: 'November' },
  { value: 12, label: 'Desember' },
];

const monthOptions = computed(() => {
  return selectedSemester.value === 'GANJIL'
    ? monthNames.filter((m) => m.value >= 7)
    : monthNames.filter((m) => m.value <= 6);
});

const periodLabel = computed(() => {
  if (selectedMonth.value !== 'ALL') {
    const found = monthNames.find((m) => String(m.value) === String(selectedMonth.value));
    return `${found ? found.label : ''} ${selectedYear.value}`;
  }
  return selectedSemester.value === 'GANJIL'
    ? `Juli – Desember ${selectedYear.value}`
    : `Januari – Juni ${selectedYear.value}`;
});

const totalAllPertemuan = computed(() => (props.laporanGuru || []).reduce((acc, r) => acc + (r.realisasi_pertemuan || 0), 0));
const totalAllJp = computed(() => (props.laporanGuru || []).reduce((acc, r) => acc + (r.realisasi_jp || 0), 0));

const onMonthChange = () => {
  effectiveWeeks.value = selectedMonth.value === 'ALL' ? 18 : 4;
  applyFilter();
};

const applyFilter = () => {
  router.get('/admin/laporan-performa', {
    semester: selectedSemester.value,
    year: selectedYear.value,
    month: selectedMonth.value,
    minggu_efektif: effectiveWeeks.value,
  }, {
    preserveState: true,
    preserveScroll: true,
  });
};

const getScoreColor = (pct) => {
  if (pct >= 90) return 'bg-emerald-400';
  if (pct >= 75) return 'bg-yellow-400';
  return 'bg-red-500';
};

const getTextColor = (pct) => {
  if (pct >= 90) return 'text-emerald-400';
  if (pct >= 75) return 'text-yellow-400';
  return 'text-red-400';
};

const downloadExcelXlsx = () => {
  let rows = [];
  let sheetName = 'Rekap Honor Guru';
  let filePrefix = 'Rekap_Mengajar_Honor_Guru';

  if (activeTab.value === 'WALI') {
    sheetName = 'Penilaian Wali Kelas';
    filePrefix = 'Laporan_Wali_Kelas';
    rows = (props.laporanWaliKelas || []).map((r, idx) => ({
      'No': idx + 1,
      'Nama Guru (Wali Kelas)': r.nama_guru,
      'Kelas Wali': r.kelas_wali,
      'Total Responden': r.total_respon,
      'Skor Kuesioner (1-5)': r.skor_kuesioner,
      'Persentase Kepuasan (%)': r.persentase,
    }));
  } else if (activeTab.value === 'SISWA') {
    sheetName = 'Top Absen Siswa';
    filePrefix = 'Laporan_Absensi_Siswa';
    rows = (props.laporanSiswa || []).map((r, idx) => ({
      'No': idx + 1,
      'NIS': r.nis,
      'Nama Siswa': r.nama_siswa,
      'Kelas': r.kelas,
      'Sakit': r.sakit,
      'Izin': r.izin,
      'Alpa': r.alpa,
      'Total Tidak Hadir': r.total_tidak_hadir,
    }));
  } else if (activeTab.value === 'TP_GURU') {
    sheetName = 'Pencapaian TP Guru';
    filePrefix = 'Evaluasi_Pencapaian_TP_Guru';
    rows = (props.tpProgressReport || []).map((r, idx) => ({
      'No': idx + 1,
      'Kode Guru': r.kode_guru || '-',
      'Nama Guru': r.nama_guru,
      'Jumlah Kelas Mapel': r.total_kelas_mapel,
      'Total Target TP x Kelas': r.total_tp_target,
      'TP Ada Materi': r.materi_done,
      'TP Ada Pertemuan KBM': r.pertemuan_done,
      'TP Ada Penilaian': r.penilaian_done,
      'TP Tuntas 3/3': r.tp_tuntas,
      'Progres Ketuntasan (%)': r.progress_pct,
      'Skor Rata-rata 3 Syarat (%)': r.criteria_score_pct,
      'Predikat Evaluasi': r.predikat,
    }));
  } else {
    rows = (props.laporanGuru || []).map((r, idx) => ({
      'No': idx + 1,
      'Kode Guru': r.kode_guru || '-',
      'Nama Guru': r.nama_guru,
      'Kelas & Mapel Diampu': r.kelas_mapel,
      'Target Pertemuan / Mgg': r.target_pertemuan_mingguan,
      'Target JP / Mgg': r.target_jp_mingguan,
      'Minggu Efektif': effectiveWeeks.value,
      'Target Pertemuan Periode': r.target_pertemuan_periode,
      'Target JP Periode': r.target_jp_periode,
      'Realisasi Pertemuan (Utama)': r.pertemuan_utama,
      'Realisasi Pertemuan (Inval)': r.pertemuan_inval,
      'Total Realisasi Pertemuan': r.realisasi_pertemuan,
      'Realisasi JP Utama': r.jp_utama,
      'Realisasi JP Inval': r.jp_inval,
      'Total Realisasi JP (Honor)': r.realisasi_jp,
      'Selisih JP': r.selisih_jp,
      'Capaian Target (%)': r.capaian_jp_pct,
    }));
  }

  if (rows.length === 0) {
    window.dispatchEvent(new CustomEvent('toast', { detail: { message: 'Tidak ada data untuk diekspor!', type: 'warning' } }));
    return;
  }

  const ws = XLSX.utils.json_to_sheet(rows);
  const wb = XLSX.utils.book_new();
  XLSX.utils.book_append_sheet(wb, ws, sheetName);

  const safePeriod = periodLabel.value.replace(/[^a-zA-Z0-9]+/g, '_');
  XLSX.writeFile(wb, `${filePrefix}_${safePeriod}.xlsx`);
};
</script>

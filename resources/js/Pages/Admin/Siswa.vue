<template>
  <Head title="Data Induk & Mutasi Siswa" />

  <AppLayout
    title="Data Induk & Mutasi Siswa"
    subtitle="Kelola siswa aktif, proses pengunduran diri / pindah beserta dokumen surat, dan pantau rekapitulasi masuk & keluar bulanan"
  >
    <!-- RINGKASAN CEPAT MUTASI BULAN TERPILIH -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
      <div class="rounded-2xl border border-slate-200 p-4" style="background: var(--card)">
        <div class="text-[11px] font-semibold text-slate-600">Siswa Aktif Saat Ini</div>
        <div class="text-2xl font-black text-slate-900 mt-1">{{ monthlyRecap?.total_siswa_aktif ?? students.total }}</div>
        <div class="text-[10px] text-slate-500 mt-0.5">Muncul di absen &amp; nilai</div>
      </div>

      <div
        @click="activeTab = 'REKAP'"
        class="rounded-2xl border border-emerald-500/20 bg-emerald-500/5 p-4 cursor-pointer hover:border-emerald-500/40 transition-colors"
      >
        <div class="text-[11px] font-semibold text-emerald-300">Masuk ({{ activeMonthLabel }})</div>
        <div class="text-2xl font-black text-emerald-400 mt-1">+{{ monthlyRecap?.masuk_total ?? 0 }}</div>
        <div class="text-[10px] text-emerald-200/70 mt-0.5">
          {{ monthlyRecap?.masuk_baru ?? 0 }} Baru • {{ monthlyRecap?.masuk_pindahan ?? 0 }} Pindahan
        </div>
      </div>

      <div
        @click="activeTab = 'REKAP'"
        class="rounded-2xl border border-rose-500/20 bg-rose-500/5 p-4 cursor-pointer hover:border-rose-500/40 transition-colors"
      >
        <div class="text-[11px] font-semibold text-rose-300">Keluar ({{ activeMonthLabel }})</div>
        <div class="text-2xl font-black text-rose-400 mt-1">-{{ monthlyRecap?.keluar_total ?? 0 }}</div>
        <div class="text-[10px] text-rose-200/70 mt-0.5">
          {{ monthlyRecap?.keluar_mengundurkan_diri ?? 0 }} Undur Diri • {{ monthlyRecap?.keluar_pindah ?? 0 }} Pindah • {{ monthlyRecap?.keluar_dikeluarkan ?? 0 }} DO
        </div>
      </div>

      <div
        @click="activeTab = 'ARSIP'"
        class="rounded-2xl border border-amber-500/20 bg-amber-500/5 p-4 cursor-pointer hover:border-amber-500/40 transition-colors"
      >
        <div class="text-[11px] font-semibold text-amber-300">Total Arsip Siswa Keluar</div>
        <div class="text-2xl font-black text-amber-400 mt-1">{{ (exitedStudents || []).length }}</div>
        <div class="text-[10px] text-amber-200/70 mt-0.5">Tersimpan beserta alasan &amp; surat</div>
      </div>
    </div>

    <!-- TABS NAVIGASI -->
    <div class="flex flex-wrap items-center gap-2 border-b border-slate-200 mb-6 pb-px">
      <button
        type="button"
        @click="activeTab = 'AKTIF'"
        class="px-4 py-2.5 text-xs font-bold uppercase tracking-wider border-b-2 transition-all -mb-px flex items-center gap-2"
        :class="activeTab === 'AKTIF' ? 'border-indigo-500 text-indigo-300' : 'border-transparent text-slate-600 hover:text-slate-900'"
      >
        <span>👥</span> Siswa Aktif ({{ students.total }})
      </button>
      <button
        type="button"
        @click="activeTab = 'REKAP'"
        class="px-4 py-2.5 text-xs font-bold uppercase tracking-wider border-b-2 transition-all -mb-px flex items-center gap-2"
        :class="activeTab === 'REKAP' ? 'border-emerald-500 text-emerald-300' : 'border-transparent text-slate-600 hover:text-slate-900'"
      >
        <span>📊</span> Rekapitulasi Masuk &amp; Keluar Bulanan
      </button>
      <button
        type="button"
        @click="activeTab = 'ARSIP'"
        class="px-4 py-2.5 text-xs font-bold uppercase tracking-wider border-b-2 transition-all -mb-px flex items-center gap-2"
        :class="activeTab === 'ARSIP' ? 'border-amber-500 text-amber-300' : 'border-transparent text-slate-600 hover:text-slate-900'"
      >
        <span>🗂️</span> Arsip Siswa Keluar ({{ (exitedStudents || []).length }})
      </button>
    </div>

    <!-- ======================================================================= -->
    <!-- TAB 1: SISWA AKTIF                                                      -->
    <!-- ======================================================================= -->
    <div v-if="activeTab === 'AKTIF'" class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-8">
      <!-- UPLOAD CARD -->
      <div class="lg:col-span-1">
        <div class="rounded-2xl border border-slate-200 p-6" style="background: var(--card)">
          <h3 class="font-bold mb-4">Import Data Siswa</h3>

          <div class="bg-indigo-500/10 border border-indigo-500/20 rounded-xl p-4 mb-5">
            <h4 class="text-xs font-bold text-indigo-400 mb-2 flex flex-wrap items-center justify-between gap-2">
              <span>📖 Petunjuk Import:</span>
              <div class="flex gap-1.5">
                <a href="/admin/siswa/export" class="px-2.5 py-1 bg-emerald-600 hover:bg-emerald-500 text-white rounded-md transition-colors text-[11px] font-bold">
                  ⬇️ Export
                </a>
                <button @click="downloadTemplate" class="px-2.5 py-1 bg-indigo-600 hover:bg-indigo-500 text-white rounded-md transition-colors text-[11px] font-bold">
                  📄 Template
                </button>
              </div>
            </h4>
            <ul class="text-[11px] text-slate-700 space-y-1.5 list-disc pl-4">
              <li>File berformat <strong>.xlsx</strong> (Excel), 4 kolom: <code class="text-indigo-300">NIS, NISN, Nama Siswa, Nama Kelas</code></li>
              <li>Siswa baru yang diimpor otomatis tercatat dalam <strong>Rekap Siswa Masuk</strong> bulan ini.</li>
              <li>
                <strong>Nama Kelas</strong> valid:
                <div class="mt-1.5 p-2 bg-black/20 rounded border border-slate-200 max-h-24 overflow-y-auto text-[10px] font-mono text-indigo-300 leading-relaxed">
                  <span v-for="(cls, index) in classes" :key="cls.id_kelas">
                    {{ cls.nama_kelas }}<span v-if="index < classes.length - 1">, </span>
                  </span>
                </div>
              </li>
            </ul>
          </div>

          <div class="border-2 border-dashed border-slate-200 rounded-xl p-8 text-center transition-colors hover:border-indigo-500/50 hover:bg-indigo-500/5 relative cursor-pointer group">
            <input
              type="file"
              accept=".xlsx,.xls,.csv"
              @change="handleFileUpload"
              class="absolute inset-0 w-full h-full opacity-0 cursor-pointer"
            />
            <div class="text-3xl mb-3 opacity-60 group-hover:opacity-100 transition-opacity">📊</div>
            <div class="text-sm font-semibold mb-1" v-if="!selectedFile">Pilih file Excel (.xlsx)</div>
            <div class="text-sm font-semibold text-indigo-400 mb-1" v-else>{{ selectedFile.name }}</div>
            <div class="text-[10px] text-slate-500">Maks. 2MB</div>
          </div>

          <button
            @click="submitImport"
            :disabled="!selectedFile || isUploading"
            class="w-full mt-4 py-2.5 rounded-lg font-bold text-sm transition-colors flex items-center justify-center gap-2"
            :class="selectedFile ? 'bg-indigo-600 hover:bg-indigo-500 text-white shadow-lg shadow-indigo-500/20' : 'bg-slate-100 text-slate-500 cursor-not-allowed'"
          >
            <span v-if="isUploading" class="w-4 h-4 rounded-full border-2 border-slate-200 border-t-white animate-spin"></span>
            {{ isUploading ? 'Memproses...' : 'Mulai Import' }}
          </button>
        </div>
      </div>

      <!-- FILTER & DATA TABLE -->
      <div class="lg:col-span-2">
        <div class="rounded-2xl border border-slate-200 flex flex-col h-full" style="background: var(--card)">
          <div class="p-5 border-b border-slate-200 flex flex-wrap items-center justify-between gap-4 bg-slate-100">
            <div class="flex items-center gap-2 flex-wrap">
              <div class="font-bold text-sm">Daftar Siswa Aktif</div>
              <button
                @click="openAddModal"
                class="px-3 py-1.5 bg-indigo-600 hover:bg-indigo-500 text-white rounded-lg text-[11px] font-bold transition-all shadow-md"
              >
                ➕ Tambah / Pindahan Masuk
              </button>
              <button
                @click="openBulkMoveModal"
                class="px-3 py-1.5 bg-emerald-600/20 hover:bg-emerald-600 text-emerald-300 hover:text-slate-900 border border-emerald-500/30 rounded-lg text-[11px] font-bold transition-all"
              >
                🎓 Pindah / Naik Kelas
              </button>
            </div>

            <select
              v-model="filterKelas"
              @change="applyFilter"
              class="bg-black/20 border border-slate-200 rounded-lg px-3 py-2 text-xs font-medium text-slate-900 focus:outline-none focus:border-indigo-500"
            >
              <option value="">Semua Kelas</option>
              <option v-for="cls in classes" :key="cls.id_kelas" :value="cls.id_kelas">
                {{ cls.nama_kelas }}
              </option>
            </select>
          </div>

          <div class="overflow-x-auto flex-1">
            <table class="w-full text-left">
              <thead>
                <tr class="border-b border-slate-200 bg-black/20">
                  <th class="px-5 py-3 text-[10px] font-semibold text-slate-500 uppercase tracking-wider">NIS / NISN</th>
                  <th class="px-5 py-3 text-[10px] font-semibold text-slate-500 uppercase tracking-wider">Nama Lengkap</th>
                  <th class="px-5 py-3 text-[10px] font-semibold text-slate-500 uppercase tracking-wider">Kelas</th>
                  <th class="px-5 py-3 text-[10px] font-semibold text-slate-500 uppercase tracking-wider text-right">Aksi</th>
                </tr>
              </thead>
              <tbody>
                <tr v-if="students.data.length === 0">
                  <td colspan="4" class="px-5 py-10 text-center text-sm text-slate-500">
                    Belum ada data siswa aktif ditemukan.
                  </td>
                </tr>
                <tr
                  v-for="siswa in students.data"
                  :key="siswa.id_siswa"
                  class="border-b border-slate-200 hover:bg-slate-100 transition-colors"
                >
                  <td class="px-5 py-3">
                    <div class="text-sm font-semibold">{{ siswa.nis }}</div>
                    <div class="text-[10px] text-slate-600 font-mono">{{ siswa.nisn || '-' }}</div>
                  </td>
                  <td class="px-5 py-3 text-sm font-medium text-slate-900">{{ siswa.nama_siswa }}</td>
                  <td class="px-5 py-3">
                    <span class="px-2 py-1 bg-slate-100 rounded text-xs font-medium border border-slate-200">
                      {{ siswa.clas?.nama_kelas || '-' }}
                    </span>
                  </td>
                  <td class="px-5 py-3 text-right">
                    <div class="inline-flex items-center gap-1.5">
                      <button
                        @click="openEditModal(siswa)"
                        class="px-2 py-1 bg-indigo-500/10 hover:bg-indigo-500 hover:text-slate-900 text-indigo-400 rounded-lg transition-colors text-[11px] font-bold"
                        title="Edit Data Siswa"
                      >
                        ✏️ Edit
                      </button>
                      <button
                        @click="openExitModal(siswa)"
                        class="px-2.5 py-1 bg-amber-500/15 hover:bg-amber-500 hover:text-black text-amber-300 border border-amber-500/25 rounded-lg transition-colors text-[11px] font-bold"
                        title="Proses Mengundurkan Diri / Pindah / Dikeluarkan beserta Alasan & Surat"
                      >
                        🚪 Keluar / Mutasi
                      </button>
                    </div>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>

          <div class="p-4 border-t border-slate-200 flex items-center justify-between text-xs text-slate-600">
            <div>Menampilkan {{ students.data.length }} dari {{ students.total }} siswa aktif</div>
            <div v-if="students.links && students.links.length > 3" class="flex gap-1">
              <button
                v-for="(lnk, idx) in students.links"
                :key="idx"
                :disabled="!lnk.url"
                @click="lnk.url && router.visit(lnk.url, { preserveScroll: true })"
                v-html="lnk.label"
                class="px-2.5 py-1 rounded text-xs"
                :class="lnk.active ? 'bg-indigo-600 text-white font-bold' : 'bg-slate-100 text-slate-600 hover:bg-slate-100 disabled:opacity-30'"
              />
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- ======================================================================= -->
    <!-- TAB 2: REKAPITULASI MASUK & KELUAR BULANAN                              -->
    <!-- ======================================================================= -->
    <div v-if="activeTab === 'REKAP'" class="space-y-6">
      <!-- Filter Bulan & Tahun + Export Excel -->
      <div class="rounded-2xl border border-slate-200 p-5 flex flex-wrap items-end justify-between gap-4" style="background: var(--card)">
        <div class="flex flex-wrap items-end gap-3">
          <div>
            <label class="block text-[10px] font-bold text-slate-500 uppercase mb-1">Bulan Rekapitulasi</label>
            <select
              v-model.number="rekapMonth"
              @change="applyFilter"
              class="bg-[#f8fafc] border border-slate-200 rounded-xl px-3.5 py-2 text-xs font-bold text-slate-900 outline-none focus:border-indigo-500"
            >
              <option v-for="m in monthList" :key="m.value" :value="m.value">{{ m.label }}</option>
            </select>
          </div>
          <div>
            <label class="block text-[10px] font-bold text-slate-500 uppercase mb-1">Tahun</label>
            <select
              v-model.number="rekapYear"
              @change="applyFilter"
              class="bg-[#f8fafc] border border-slate-200 rounded-xl px-3.5 py-2 text-xs font-bold text-slate-900 outline-none focus:border-indigo-500"
            >
              <option v-for="y in yearOptions" :key="y" :value="y">{{ y }}</option>
            </select>
          </div>
        </div>

        <button
          @click="exportMutasiExcel"
          class="px-4 py-2.5 bg-emerald-600 hover:bg-emerald-500 text-white rounded-xl text-xs font-bold shadow-lg shadow-emerald-500/20 flex items-center gap-2"
        >
          <span>📥</span> Ekspor Excel Rekap Mutasi ({{ activeMonthLabel }})
        </button>
      </div>

      <!-- Ringkasan Rinci Masuk vs Keluar -->
      <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
        <div class="rounded-2xl border border-emerald-500/25 bg-emerald-500/5 p-5">
          <div class="text-xs font-bold text-emerald-300 uppercase">🟢 Siswa Masuk — {{ activeMonthLabel }}</div>
          <div class="text-3xl font-black text-emerald-400 mt-2">{{ monthlyRecap?.masuk_total ?? 0 }} <span class="text-sm font-semibold">Siswa</span></div>
          <div class="mt-3 pt-3 border-t border-emerald-500/15 flex justify-between text-xs text-slate-700">
            <span>Siswa Baru: <strong class="text-slate-900">{{ monthlyRecap?.masuk_baru ?? 0 }}</strong></span>
            <span>Pindahan Masuk: <strong class="text-slate-900">{{ monthlyRecap?.masuk_pindahan ?? 0 }}</strong></span>
          </div>
        </div>

        <div class="rounded-2xl border border-rose-500/25 bg-rose-500/5 p-5">
          <div class="text-xs font-bold text-rose-300 uppercase">🔴 Siswa Keluar — {{ activeMonthLabel }}</div>
          <div class="text-3xl font-black text-rose-400 mt-2">{{ monthlyRecap?.keluar_total ?? 0 }} <span class="text-sm font-semibold">Siswa</span></div>
          <div class="mt-3 pt-3 border-t border-rose-500/15 flex flex-wrap justify-between gap-2 text-xs text-slate-700">
            <span>Undur Diri: <strong class="text-slate-900">{{ monthlyRecap?.keluar_mengundurkan_diri ?? 0 }}</strong></span>
            <span>Pindah: <strong class="text-slate-900">{{ monthlyRecap?.keluar_pindah ?? 0 }}</strong></span>
            <span>Dikeluarkan: <strong class="text-slate-900">{{ monthlyRecap?.keluar_dikeluarkan ?? 0 }}</strong></span>
          </div>
        </div>

        <div class="rounded-2xl border border-indigo-500/25 bg-indigo-500/5 p-5">
          <div class="text-xs font-bold text-indigo-300 uppercase">📈 Selisih Mutasi Bulan Ini</div>
          <div class="text-3xl font-black mt-2" :class="netMutation >= 0 ? 'text-emerald-400' : 'text-rose-400'">
            {{ netMutation >= 0 ? `+${netMutation}` : netMutation }} <span class="text-sm font-semibold">Siswa</span>
          </div>
          <div class="mt-3 pt-3 border-t border-indigo-500/15 text-xs text-slate-700">
            Total Siswa Aktif Sekarang: <strong class="text-slate-900">{{ monthlyRecap?.total_siswa_aktif ?? 0 }} Siswa</strong>
          </div>
        </div>
      </div>

      <!-- Tabel Rincian Mutasi Bulan Ini -->
      <div class="rounded-2xl border border-slate-200 overflow-hidden" style="background: var(--card)">
        <div class="p-5 border-b border-slate-200 flex items-center justify-between bg-slate-100">
          <div class="font-bold text-sm">Daftar Mutasi Masuk &amp; Keluar — {{ activeMonthLabel }}</div>
          <div class="text-xs text-slate-600">{{ (monthlyMutations || []).length }} Catatan</div>
        </div>

        <div class="overflow-x-auto">
          <table class="w-full text-left">
            <thead>
              <tr class="border-b border-slate-200 bg-black/25">
                <th class="px-4 py-3 text-[10px] font-bold text-slate-600 uppercase">Tanggal</th>
                <th class="px-4 py-3 text-[10px] font-bold text-slate-600 uppercase">Status Mutasi</th>
                <th class="px-4 py-3 text-[10px] font-bold text-slate-600 uppercase">Siswa &amp; Kelas</th>
                <th class="px-4 py-3 text-[10px] font-bold text-slate-600 uppercase">Alasan &amp; Sekolah Asal/Tujuan</th>
                <th class="px-4 py-3 text-[10px] font-bold text-slate-600 uppercase text-right">Dokumen Surat</th>
              </tr>
            </thead>
            <tbody>
              <tr v-if="!monthlyMutations || monthlyMutations.length === 0">
                <td colspan="5" class="px-5 py-12 text-center text-sm text-slate-500">
                  Belum ada catatan siswa masuk atau keluar pada bulan {{ activeMonthLabel }}.
                </td>
              </tr>
              <tr
                v-for="item in monthlyMutations"
                :key="item.id"
                class="border-b border-slate-200 hover:bg-slate-100 transition-colors"
              >
                <td class="px-4 py-3.5 text-xs font-mono text-slate-700 whitespace-nowrap">{{ item.tanggal_mutasi }}</td>
                <td class="px-4 py-3.5">
                  <span
                    class="px-2.5 py-1 rounded-lg text-[10px] font-black border inline-block"
                    :class="item.tipe === 'MASUK'
                      ? 'bg-emerald-500/15 text-emerald-300 border-emerald-500/30'
                      : 'bg-rose-500/15 text-rose-300 border-rose-500/30'"
                  >
                    {{ item.tipe === 'MASUK' ? '🟢 MASUK' : '🔴 KELUAR' }} • {{ formatKategori(item.kategori) }}
                  </span>
                </td>
                <td class="px-4 py-3.5">
                  <div class="text-sm font-bold text-slate-900">{{ item.nama_siswa }}</div>
                  <div class="text-[11px] text-slate-600 font-mono">NIS: {{ item.nis }} • Kelas: {{ item.nama_kelas }}</div>
                </td>
                <td class="px-4 py-3.5 text-xs text-slate-700 max-w-md">
                  <div>{{ item.alasan || '-' }}</div>
                  <div v-if="item.sekolah_asal_tujuan" class="text-[11px] text-indigo-300 mt-0.5">
                    🏫 {{ item.tipe === 'MASUK' ? 'Asal:' : 'Tujuan:' }} {{ item.sekolah_asal_tujuan }}
                  </div>
                  <div v-if="item.nomor_surat" class="text-[10px] text-slate-600 font-mono mt-0.5">
                    No. Surat: {{ item.nomor_surat }}
                  </div>
                </td>
                <td class="px-4 py-3.5 text-right whitespace-nowrap">
                  <a
                    v-if="item.file_surat"
                    :href="item.file_surat"
                    target="_blank"
                    class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-indigo-500/15 hover:bg-indigo-600 text-indigo-300 hover:text-slate-900 border border-indigo-500/30 text-xs font-bold transition-all"
                  >
                    📄 Lihat Surat
                  </a>
                  <span v-else class="text-[11px] text-slate-500 italic">Tidak ada file</span>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <!-- ======================================================================= -->
    <!-- TAB 3: ARSIP SISWA KELUAR / NONAKTIF                                    -->
    <!-- ======================================================================= -->
    <div v-if="activeTab === 'ARSIP'" class="rounded-2xl border border-slate-200 overflow-hidden" style="background: var(--card)">
      <div class="p-5 border-b border-slate-200 flex flex-wrap items-center justify-between gap-4 bg-slate-100">
        <div>
          <div class="font-bold text-sm text-slate-900">Arsip Siswa Mengundurkan Diri, Pindah &amp; Dikeluarkan</div>
          <div class="text-xs text-slate-600">Siswa di daftar ini tidak muncul di absen harian guru, tetapi seluruh histori nilai, SP, dan suratnya tetap tersimpan.</div>
        </div>
        <input
          v-model="arsipSearch"
          type="text"
          placeholder="🔍 Cari nama, NIS, atau alasan..."
          class="bg-black/25 border border-slate-200 rounded-xl px-3.5 py-2 text-xs text-slate-900 placeholder-slate-500 outline-none focus:border-amber-500 w-64"
        />
      </div>

      <div class="overflow-x-auto">
        <table class="w-full text-left">
          <thead>
            <tr class="border-b border-slate-200 bg-black/25">
              <th class="px-5 py-3 text-[10px] font-bold text-slate-600 uppercase">Siswa &amp; Kelas Terakhir</th>
              <th class="px-5 py-3 text-[10px] font-bold text-slate-600 uppercase">Status &amp; Tgl Keluar</th>
              <th class="px-5 py-3 text-[10px] font-bold text-slate-600 uppercase">Alasan &amp; Keterangan</th>
              <th class="px-5 py-3 text-[10px] font-bold text-slate-600 uppercase">Surat</th>
              <th class="px-5 py-3 text-[10px] font-bold text-slate-600 uppercase text-right">Aksi</th>
            </tr>
          </thead>
          <tbody>
            <tr v-if="filteredExitedStudents.length === 0">
              <td colspan="5" class="px-5 py-12 text-center text-sm text-slate-500">
                Belum ada arsip siswa keluar.
              </td>
            </tr>
            <tr
              v-for="s in filteredExitedStudents"
              :key="s.id_siswa"
              class="border-b border-slate-200 hover:bg-slate-100 transition-colors"
            >
              <td class="px-5 py-3.5">
                <div class="text-sm font-bold text-slate-900">{{ s.nama_siswa }}</div>
                <div class="text-[11px] text-slate-600 font-mono">NIS: {{ s.nis }} • Kelas Terakhir: {{ s.kelas_terakhir }}</div>
              </td>
              <td class="px-5 py-3.5">
                <span class="px-2.5 py-0.5 rounded-md bg-rose-500/15 border border-rose-500/30 text-rose-300 text-[10px] font-bold">
                  {{ formatKategori(s.status_siswa) }}
                </span>
                <div class="text-[11px] text-slate-600 font-mono mt-1">{{ s.tanggal_keluar }}</div>
              </td>
              <td class="px-5 py-3.5 text-xs text-slate-700 max-w-md">
                <div>{{ s.alasan_keluar || '-' }}</div>
                <div v-if="s.sekolah_tujuan" class="text-[11px] text-indigo-300 mt-0.5">Tujuan: {{ s.sekolah_tujuan }}</div>
                <div v-if="s.nomor_surat_keluar" class="text-[10px] text-slate-600 font-mono mt-0.5">No. Surat: {{ s.nomor_surat_keluar }}</div>
              </td>
              <td class="px-5 py-3.5">
                <a
                  v-if="s.file_surat_keluar"
                  :href="s.file_surat_keluar"
                  target="_blank"
                  class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-indigo-500/15 hover:bg-indigo-600 text-indigo-300 hover:text-slate-900 border border-indigo-500/25 text-[11px] font-bold"
                >
                  📄 Buka Surat
                </a>
                <span v-else class="text-[11px] text-slate-500 italic">-</span>
              </td>
              <td class="px-5 py-3.5 text-right whitespace-nowrap">
                <div class="inline-flex items-center gap-1.5">
                  <button
                    @click="restoreStudent(s)"
                    class="px-2.5 py-1.5 rounded-lg bg-emerald-500/15 hover:bg-emerald-600 text-emerald-300 hover:text-slate-900 border border-emerald-500/25 text-[11px] font-bold"
                    title="Aktifkan kembali siswa ke kelasnya"
                  >
                    ♻️ Pulihkan
                  </button>
                  <button
                    @click="deleteStudent(s.id_siswa)"
                    class="px-2 py-1.5 rounded-lg bg-rose-500/10 hover:bg-rose-600 text-rose-400 hover:text-slate-900 text-[11px] font-bold"
                    title="Hapus permanen dari database"
                  >
                    🗑️
                  </button>
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    <!-- ======================================================================= -->
    <!-- MODAL TAMBAH / EDIT SISWA (+ DUKUNGAN PINDAHAN MASUK & SURAT)           -->
    <!-- ======================================================================= -->
    <div v-if="showStudentModal" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/80 backdrop-blur-sm">
      <div class="bg-[#ffffff] rounded-2xl border border-slate-200 shadow-2xl w-full max-w-lg overflow-hidden flex flex-col max-h-[90vh]">
        <div class="p-5 border-b border-slate-200 flex items-center justify-between bg-slate-100">
          <h2 class="text-sm font-bold text-slate-900 flex items-center gap-2">
            <span>{{ isEditing ? '✏️' : '➕' }}</span> {{ isEditing ? 'Edit Data Siswa' : 'Tambah Siswa Baru / Pindahan Masuk' }}
          </h2>
          <button @click="showStudentModal = false" class="text-slate-600 hover:text-slate-900 text-2xl leading-none">&times;</button>
        </div>

        <form @submit.prevent="submitStudentForm" class="p-6 space-y-4 overflow-y-auto">
          <div class="space-y-1.5">
            <label class="text-xs font-semibold text-slate-600">Nama Lengkap Siswa *</label>
            <input v-model="studentForm.nama_siswa" type="text" required placeholder="Contoh: Ahmad Budi" class="w-full bg-black/30 border border-slate-200 rounded-xl px-4 py-2.5 text-xs text-slate-900 outline-none focus:border-indigo-500" />
          </div>

          <div class="grid grid-cols-2 gap-3">
            <div class="space-y-1.5">
              <label class="text-xs font-semibold text-slate-600">NIS *</label>
              <input v-model="studentForm.nis" type="text" required placeholder="20261001" class="w-full bg-black/30 border border-slate-200 rounded-xl px-4 py-2.5 text-xs text-slate-900 outline-none focus:border-indigo-500" />
            </div>
            <div class="space-y-1.5">
              <label class="text-xs font-semibold text-slate-600">NISN (Opsional)</label>
              <input v-model="studentForm.nisn" type="text" placeholder="0012345678" class="w-full bg-black/30 border border-slate-200 rounded-xl px-4 py-2.5 text-xs text-slate-900 outline-none focus:border-indigo-500" />
            </div>
          </div>

          <div class="space-y-1.5">
            <label class="text-xs font-semibold text-slate-600">Kelas *</label>
            <select v-model="studentForm.id_kelas" required class="w-full bg-black/30 border border-slate-200 rounded-xl px-4 py-2.5 text-xs text-slate-900 outline-none focus:border-indigo-500">
              <option value="" disabled>Pilih Kelas...</option>
              <option v-for="cls in classes" :key="cls.id_kelas" :value="cls.id_kelas">{{ cls.nama_kelas }}</option>
            </select>
          </div>

          <template v-if="!isEditing">
            <div class="grid grid-cols-2 gap-3 pt-2 border-t border-slate-200">
              <div class="space-y-1.5">
                <label class="text-xs font-semibold text-slate-600">Jenis Masuk</label>
                <select v-model="studentForm.jenis_masuk" class="w-full bg-black/30 border border-slate-200 rounded-xl px-3.5 py-2.5 text-xs text-slate-900 outline-none focus:border-indigo-500">
                  <option value="SISWA_BARU">Siswa Baru</option>
                  <option value="PINDAHAN_MASUK">Pindahan Masuk (Mutasi)</option>
                </select>
              </div>
              <div class="space-y-1.5">
                <label class="text-xs font-semibold text-slate-600">Tanggal Masuk</label>
                <input v-model="studentForm.tanggal_masuk" type="date" class="w-full bg-black/30 border border-slate-200 rounded-xl px-3.5 py-2.5 text-xs text-slate-900 outline-none focus:border-indigo-500" />
              </div>
            </div>

            <div v-if="studentForm.jenis_masuk === 'PINDAHAN_MASUK'" class="space-y-3 bg-indigo-500/5 border border-indigo-500/20 p-3.5 rounded-xl">
              <div class="space-y-1">
                <label class="text-xs font-semibold text-slate-700">Sekolah Asal</label>
                <input v-model="studentForm.asal_sekolah" type="text" placeholder="Nama sekolah asal..." class="w-full bg-black/30 border border-slate-200 rounded-xl px-3.5 py-2 text-xs text-slate-900" />
              </div>
              <div class="space-y-1">
                <label class="text-xs font-semibold text-slate-700">Nomor Surat Pindah Masuk (Opsional)</label>
                <input v-model="studentForm.nomor_surat" type="text" placeholder="421.3/..." class="w-full bg-black/30 border border-slate-200 rounded-xl px-3.5 py-2 text-xs text-slate-900" />
              </div>
              <div class="space-y-1">
                <label class="text-xs font-semibold text-slate-700">Upload Surat Pindah Masuk (PDF/JPG/PNG, Maks 5MB)</label>
                <input type="file" accept=".pdf,.jpg,.jpeg,.png" @change="e => studentForm.file_surat = e.target.files[0]" class="w-full text-xs text-slate-700" />
              </div>
            </div>
          </template>

          <div v-if="studentForm.hasErrors" class="text-xs text-rose-400 bg-rose-500/10 border border-rose-500/20 p-3 rounded-xl">
            <ul class="list-disc pl-4 space-y-1">
              <li v-for="(err, key) in studentForm.errors" :key="key">{{ err }}</li>
            </ul>
          </div>

          <div class="flex justify-end gap-3 pt-4 border-t border-slate-200">
            <button type="button" @click="showStudentModal = false" class="px-4 py-2 rounded-xl text-xs font-bold bg-slate-100 hover:bg-slate-100 text-slate-700">Batal</button>
            <button type="submit" :disabled="studentForm.processing" class="px-4 py-2 rounded-xl text-xs font-bold bg-indigo-600 hover:bg-indigo-500 text-white disabled:opacity-50">
              {{ studentForm.processing ? 'Menyimpan...' : (isEditing ? 'Simpan Perubahan' : 'Simpan Siswa') }}
            </button>
          </div>
        </form>
      </div>
    </div>

    <!-- ======================================================================= -->
    <!-- MODAL PROSES SISWA KELUAR (UNDUR DIRI / PINDAH / DIKELUARKAN + SURAT)   -->
    <!-- ======================================================================= -->
    <div v-if="showExitModal" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/80 backdrop-blur-sm">
      <div class="bg-[#f1f5f9] rounded-2xl border border-slate-200 shadow-2xl w-full max-w-lg overflow-hidden flex flex-col max-h-[90vh]">
        <div class="px-6 py-4 border-b border-slate-200 flex items-center justify-between bg-rose-500/15">
          <div>
            <h2 class="text-sm font-black text-slate-900">🚪 Proses Siswa Keluar / Mutasi</h2>
            <p class="text-[11px] text-rose-200/80">{{ targetExitStudent?.nama_siswa }} (NIS: {{ targetExitStudent?.nis }} • {{ targetExitStudent?.clas?.nama_kelas }})</p>
          </div>
          <button @click="showExitModal = false" class="text-slate-600 hover:text-slate-900 text-2xl leading-none">&times;</button>
        </div>

        <form @submit.prevent="submitExitForm" class="p-6 space-y-4 overflow-y-auto">
          <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div>
              <label class="block text-[11px] uppercase font-bold text-slate-600 mb-1.5">Jenis Keluar *</label>
              <select
                v-model="exitForm.kategori_keluar"
                required
                class="w-full bg-[#f8fafc] border border-slate-200 rounded-xl px-3.5 py-2.5 text-xs font-bold text-slate-900 outline-none focus:border-rose-500"
              >
                <option value="MENGUNDURKAN_DIRI">Mengundurkan Diri</option>
                <option value="PINDAH_SEKOLAH">Pindah Sekolah (Mutasi Keluar)</option>
                <option value="DIKELUARKAN">Dikeluarkan / Dikembalikan ke Ortu (DO)</option>
              </select>
            </div>

            <div>
              <label class="block text-[11px] uppercase font-bold text-slate-600 mb-1.5">Tanggal Efektif Keluar *</label>
              <input
                v-model="exitForm.tanggal_keluar"
                type="date"
                required
                class="w-full bg-[#f8fafc] border border-slate-200 rounded-xl px-3.5 py-2.5 text-xs text-slate-900 outline-none focus:border-rose-500"
              />
            </div>
          </div>

          <div>
            <label class="block text-[11px] uppercase font-bold text-slate-600 mb-1.5">Alasan Mengundurkan Diri / Pindah / Dikeluarkan *</label>
            <textarea
              v-model="exitForm.alasan_keluar"
              rows="3"
              required
              placeholder="Tuliskan alasan lengkap (contoh: Mengikuti orang tua pindah tugas ke luar kota / Mengundurkan diri atas permohonan orang tua / Pelanggaran berat SP-3)..."
              class="w-full bg-[#f8fafc] border border-slate-200 rounded-xl p-3.5 text-xs text-slate-900 outline-none focus:border-rose-500"
            ></textarea>
          </div>

          <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div>
              <label class="block text-[11px] uppercase font-bold text-slate-600 mb-1.5">Sekolah Tujuan (Jika Pindah)</label>
              <input
                v-model="exitForm.sekolah_tujuan"
                type="text"
                placeholder="Contoh: SMKN 2 Bekasi"
                class="w-full bg-[#f8fafc] border border-slate-200 rounded-xl px-3.5 py-2 text-xs text-slate-900 outline-none focus:border-rose-500"
              />
            </div>
            <div>
              <label class="block text-[11px] uppercase font-bold text-slate-600 mb-1.5">Nomor Surat / SK</label>
              <input
                v-model="exitForm.nomor_surat"
                type="text"
                placeholder="Contoh: 421.5/102/TU/2026"
                class="w-full bg-[#f8fafc] border border-slate-200 rounded-xl px-3.5 py-2 text-xs text-slate-900 outline-none focus:border-rose-500 font-mono"
              />
            </div>
          </div>

          <div class="p-3.5 rounded-xl bg-black/25 border border-slate-200 space-y-1.5">
            <label class="block text-[11px] uppercase font-bold text-amber-300">
              📎 Upload Surat Pengunduran Diri / Surat Pindah / SK (PDF / Foto, Maks 5MB)
            </label>
            <input
              type="file"
              accept=".pdf,.jpg,.jpeg,.png"
              @change="e => exitForm.file_surat = e.target.files[0]"
              class="w-full text-xs text-slate-700 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-bold file:bg-indigo-600 file:text-white hover:file:bg-indigo-500"
            />
            <p class="text-[10px] text-slate-600">
              Setelah disimpan, siswa otomatis dinonaktifkan dari daftar absen guru &amp; masuk ke Rekapitulasi Siswa Keluar.
            </p>
          </div>

          <div class="flex justify-end gap-3 pt-3 border-t border-slate-200">
            <button type="button" @click="showExitModal = false" class="px-4 py-2 rounded-xl text-xs font-bold bg-slate-100 hover:bg-slate-100 text-slate-700">
              Batal
            </button>
            <button type="submit" :disabled="exitForm.processing" class="px-5 py-2 rounded-xl text-xs font-bold bg-rose-600 hover:bg-rose-500 text-white shadow-lg shadow-rose-600/20 disabled:opacity-50">
              {{ exitForm.processing ? 'Memproses...' : 'Simpan & Proses Keluar' }}
            </button>
          </div>
        </form>
      </div>
    </div>

    <!-- BULK MOVE / KENAIKAN KELAS MODAL -->
    <div v-if="showBulkMoveModal" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/80 backdrop-blur-sm">
      <div class="bg-[#ffffff] rounded-2xl border border-slate-200 shadow-2xl w-full max-w-md overflow-hidden">
        <div class="p-5 border-b border-slate-200 flex items-center justify-between bg-emerald-500/10">
          <h2 class="text-sm font-bold text-slate-900 flex items-center gap-2">
            <span>🎓</span> Pindah / Kenaikan Kelas Massal
          </h2>
          <button @click="showBulkMoveModal = false" class="text-slate-600 hover:text-slate-900 text-2xl leading-none">&times;</button>
        </div>

        <form @submit.prevent="submitBulkMove" class="p-6 space-y-4">
          <p class="text-xs text-slate-600">
            Pindahkan seluruh siswa aktif dari kelas asal ke kelas tujuan (misal: kenaikan kelas X → XI atau pindah rombel).
          </p>

          <div class="space-y-1.5">
            <label class="text-xs font-semibold text-slate-600">Kelas Asal</label>
            <select v-model="bulkMoveForm.source_kelas_id" required class="w-full bg-black/30 border border-slate-200 rounded-xl px-4 py-2.5 text-xs text-slate-900">
              <option value="" disabled>Pilih Kelas Asal...</option>
              <option v-for="cls in classes" :key="'src-'+cls.id_kelas" :value="cls.id_kelas">{{ cls.nama_kelas }}</option>
            </select>
          </div>

          <div class="space-y-1.5">
            <label class="text-xs font-semibold text-slate-600">Kelas Tujuan</label>
            <select v-model="bulkMoveForm.target_kelas_id" required class="w-full bg-black/30 border border-slate-200 rounded-xl px-4 py-2.5 text-xs text-slate-900">
              <option value="" disabled>Pilih Kelas Tujuan...</option>
              <option v-for="cls in classes" :key="'dst-'+cls.id_kelas" :value="cls.id_kelas">{{ cls.nama_kelas }}</option>
            </select>
          </div>

          <div class="flex justify-end gap-3 pt-4 border-t border-slate-200">
            <button type="button" @click="showBulkMoveModal = false" class="px-4 py-2 rounded-xl text-xs font-bold bg-slate-100 hover:bg-slate-100 text-slate-700">Batal</button>
            <button type="submit" :disabled="bulkMoveForm.processing" class="px-4 py-2 rounded-xl text-xs font-bold bg-emerald-600 hover:bg-emerald-500 text-white disabled:opacity-50">
              {{ bulkMoveForm.processing ? 'Memindahkan...' : 'Pindahkan Semua Siswa' }}
            </button>
          </div>
        </form>
      </div>
    </div>

    <!-- PREVIEW MODAL (KARANTINA IMPORT) -->
    <div v-if="showPreview" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/80 backdrop-blur-sm">
      <div class="bg-[#ffffff] rounded-2xl border border-slate-200 shadow-2xl w-full max-w-5xl max-h-[90vh] flex flex-col overflow-hidden">
        <div class="p-5 border-b border-slate-200 flex items-center justify-between bg-slate-100">
          <h2 class="text-lg font-bold text-slate-900 flex items-center gap-2">
            <span>🛡️</span> Karantina Data Import
          </h2>
          <button @click="showPreview = false" class="text-slate-600 hover:text-slate-900 text-2xl leading-none">&times;</button>
        </div>

        <div class="p-5 bg-indigo-500/10 border-b border-indigo-500/20 text-sm text-indigo-200">
          Ada <strong>{{ previewData.filter(d => d.status === 'ERROR').length }}</strong> baris bermasalah dari total {{ previewData.length }} data.
        </div>

        <div class="flex-1 overflow-auto p-5">
          <table class="w-full text-left text-sm whitespace-nowrap">
            <thead>
              <tr class="border-b border-slate-200 text-slate-600">
                <th class="py-3 px-4 font-semibold">ID Internal</th>
                <th class="py-3 px-4 font-semibold">NIS</th>
                <th class="py-3 px-4 font-semibold">NISN</th>
                <th class="py-3 px-4 font-semibold">Nama Lengkap</th>
                <th class="py-3 px-4 font-semibold">Kelas</th>
                <th class="py-3 px-4 font-semibold">Status</th>
              </tr>
            </thead>
            <tbody>
              <tr
                v-for="(row, idx) in previewData"
                :key="idx"
                class="border-b border-slate-200"
                :class="row.status === 'ERROR' ? 'bg-red-500/10' : 'hover:bg-slate-100'"
              >
                <td class="py-2 px-4 text-slate-600">{{ row.id_internal || 'BARU' }}</td>
                <td class="py-2 px-4">
                  <input v-model="row.nis" type="text" class="bg-black/20 border border-slate-200 rounded px-2 py-1 w-24 text-slate-900" @input="revalidateRow(idx)" />
                </td>
                <td class="py-2 px-4">
                  <input v-model="row.nisn" type="text" class="bg-black/20 border border-slate-200 rounded px-2 py-1 w-28 text-slate-900" @input="revalidateRow(idx)" />
                </td>
                <td class="py-2 px-4 text-slate-900">{{ row.nama }}</td>
                <td class="py-2 px-4 text-slate-900">{{ row.kelas }}</td>
                <td class="py-2 px-4">
                  <span v-if="row.status === 'VALID'" class="px-2 py-1 bg-emerald-500/20 text-emerald-400 rounded text-xs font-bold border border-emerald-500/30">Aman</span>
                  <div v-else class="flex flex-col gap-1">
                    <span class="px-2 py-1 bg-red-500/20 text-red-400 rounded text-xs font-bold border border-red-500/30 inline-block w-max">Error</span>
                    <span class="text-[10px] text-red-300 max-w-xs whitespace-normal leading-tight">{{ row.error_msg }}</span>
                  </div>
                </td>
              </tr>
            </tbody>
          </table>
        </div>

        <div class="p-5 border-t border-slate-200 flex justify-end gap-3 bg-slate-100">
          <button @click="showPreview = false" class="px-5 py-2 rounded-lg font-bold text-sm bg-slate-100 hover:bg-slate-100">Batal</button>
          <button
            @click="confirmImport"
            :disabled="hasErrors || isConfirming"
            class="px-5 py-2 rounded-lg font-bold text-sm transition-colors shadow-lg flex items-center gap-2"
            :class="(!hasErrors && !isConfirming) ? 'bg-emerald-600 hover:bg-emerald-500 text-white' : 'bg-slate-600 text-slate-600 cursor-not-allowed'"
          >
            {{ isConfirming ? 'Menyimpan...' : 'Simpan Permanen' }}
          </button>
        </div>
      </div>
    </div>
  </AppLayout>
</template>

<script setup>
import { ref, watch, computed } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import * as XLSX from 'xlsx';
import axios from 'axios';

const props = defineProps({
  students: Object,
  classes: Array,
  filters: Object,
  monthlyMutations: Array,
  monthlyRecap: Object,
  exitedStudents: Array,
});

const activeTab = ref('AKTIF');
const filterKelas = ref(props.filters?.id_kelas || '');
const rekapMonth = ref(props.filters?.bulan || (new Date().getMonth() + 1));
const rekapYear = ref(props.filters?.tahun || new Date().getFullYear());
const arsipSearch = ref('');

const monthList = [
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

const currentYear = new Date().getFullYear();
const yearOptions = [currentYear - 2, currentYear - 1, currentYear, currentYear + 1];

const activeMonthLabel = computed(() => {
  const m = monthList.find((x) => Number(x.value) === Number(rekapMonth.value));
  return `${m ? m.label : ''} ${rekapYear.value}`;
});

const netMutation = computed(() => {
  return (props.monthlyRecap?.masuk_total ?? 0) - (props.monthlyRecap?.keluar_total ?? 0);
});

const filteredExitedStudents = computed(() => {
  const list = props.exitedStudents || [];
  if (!arsipSearch.value) return list;
  const q = arsipSearch.value.toLowerCase();
  return list.filter((s) =>
    s.nama_siswa?.toLowerCase().includes(q) ||
    s.nis?.toLowerCase().includes(q) ||
    s.alasan_keluar?.toLowerCase().includes(q) ||
    s.kelas_terakhir?.toLowerCase().includes(q)
  );
});

const formatKategori = (kat) => {
  const map = {
    SISWA_BARU: 'Siswa Baru',
    PINDAHAN_MASUK: 'Pindahan Masuk',
    MENGUNDURKAN_DIRI: 'Mengundurkan Diri',
    PINDAH_SEKOLAH: 'Pindah Sekolah',
    DIKELUARKAN: 'Dikeluarkan (DO)',
  };
  return map[kat] || kat;
};

// ---- Student Add / Edit ----
const showStudentModal = ref(false);
const isEditing = ref(false);
const editingStudentId = ref(null);
const todayStr = new Date().toISOString().slice(0, 10);

const studentForm = useForm({
  nis: '',
  nisn: '',
  nama_siswa: '',
  id_kelas: '',
  jenis_masuk: 'SISWA_BARU',
  tanggal_masuk: todayStr,
  asal_sekolah: '',
  nomor_surat: '',
  file_surat: null,
});

const openAddModal = () => {
  studentForm.clearErrors();
  studentForm.reset();
  studentForm.jenis_masuk = 'SISWA_BARU';
  studentForm.tanggal_masuk = todayStr;
  studentForm.file_surat = null;
  isEditing.value = false;
  editingStudentId.value = null;
  showStudentModal.value = true;
};

const openEditModal = (siswa) => {
  studentForm.clearErrors();
  studentForm.nis = siswa.nis;
  studentForm.nisn = siswa.nisn || '';
  studentForm.nama_siswa = siswa.nama_siswa;
  studentForm.id_kelas = siswa.id_kelas;
  isEditing.value = true;
  editingStudentId.value = siswa.id_siswa;
  showStudentModal.value = true;
};

const submitStudentForm = () => {
  if (isEditing.value) {
    studentForm.put(`/admin/siswa/${editingStudentId.value}`, {
      preserveScroll: true,
      onSuccess: () => { showStudentModal.value = false; },
    });
  } else {
    studentForm.post('/admin/siswa', {
      forceFormData: true,
      preserveScroll: true,
      onSuccess: () => { showStudentModal.value = false; },
    });
  }
};

// ---- Exit / Mutasi Keluar Modal ----
const showExitModal = ref(false);
const targetExitStudent = ref(null);

const exitForm = useForm({
  kategori_keluar: 'MENGUNDURKAN_DIRI',
  tanggal_keluar: todayStr,
  alasan_keluar: '',
  sekolah_tujuan: '',
  nomor_surat: '',
  file_surat: null,
});

const openExitModal = (siswa) => {
  targetExitStudent.value = siswa;
  exitForm.clearErrors();
  exitForm.kategori_keluar = 'MENGUNDURKAN_DIRI';
  exitForm.tanggal_keluar = todayStr;
  exitForm.alasan_keluar = '';
  exitForm.sekolah_tujuan = '';
  exitForm.nomor_surat = '';
  exitForm.file_surat = null;
  showExitModal.value = true;
};

const submitExitForm = () => {
  if (!targetExitStudent.value) return;
  exitForm.post(`/admin/siswa/${targetExitStudent.value.id_siswa}/keluar`, {
    forceFormData: true,
    preserveScroll: true,
    onSuccess: () => { showExitModal.value = false; },
  });
};

const restoreStudent = (siswa) => {
  if (!confirm(`Aktifkan kembali "${siswa.nama_siswa}" ke daftar siswa aktif?`)) return;
  router.post(`/admin/siswa/${siswa.id_siswa}/pulihkan`, {}, { preserveScroll: true });
};

const deleteStudent = (id) => {
  if (confirm('PERINGATAN: Hapus permanen akan menghapus seluruh histori nilai, absensi, dan SP siswa ini. Lanjutkan?')) {
    router.delete(`/admin/siswa/${id}`, { preserveScroll: true });
  }
};

// ---- Bulk Move ----
const showBulkMoveModal = ref(false);
const bulkMoveForm = useForm({
  source_kelas_id: '',
  target_kelas_id: '',
});

const openBulkMoveModal = () => {
  bulkMoveForm.source_kelas_id = filterKelas.value || '';
  bulkMoveForm.target_kelas_id = '';
  showBulkMoveModal.value = true;
};

const submitBulkMove = () => {
  bulkMoveForm.post('/admin/siswa/bulk-move', {
    preserveScroll: true,
    onSuccess: () => { showBulkMoveModal.value = false; },
  });
};

// ---- Export Excel Rekap Mutasi Bulanan ----
const exportMutasiExcel = () => {
  const rows = (props.monthlyMutations || []).map((item, idx) => ({
    'No': idx + 1,
    'Tanggal': item.tanggal_mutasi,
    'Tipe Mutasi': item.tipe,
    'Kategori': formatKategori(item.kategori),
    'NIS': item.nis,
    'NISN': item.nisn,
    'Nama Siswa': item.nama_siswa,
    'Kelas': item.nama_kelas,
    'Alasan / Keterangan': item.alasan || '-',
    'Sekolah Asal / Tujuan': item.sekolah_asal_tujuan || '-',
    'Nomor Surat': item.nomor_surat || '-',
    'Lampiran Surat': item.file_surat ? window.location.origin + item.file_surat : 'Tidak ada',
  }));

  const summaryRows = [
    { 'Keterangan': `Periode Rekapitulasi`, 'Jumlah': activeMonthLabel.value },
    { 'Keterangan': 'Total Siswa Masuk', 'Jumlah': props.monthlyRecap?.masuk_total ?? 0 },
    { 'Keterangan': ' - Siswa Baru', 'Jumlah': props.monthlyRecap?.masuk_baru ?? 0 },
    { 'Keterangan': ' - Pindahan Masuk', 'Jumlah': props.monthlyRecap?.masuk_pindahan ?? 0 },
    { 'Keterangan': 'Total Siswa Keluar', 'Jumlah': props.monthlyRecap?.keluar_total ?? 0 },
    { 'Keterangan': ' - Mengundurkan Diri', 'Jumlah': props.monthlyRecap?.keluar_mengundurkan_diri ?? 0 },
    { 'Keterangan': ' - Pindah Sekolah', 'Jumlah': props.monthlyRecap?.keluar_pindah ?? 0 },
    { 'Keterangan': ' - Dikeluarkan (DO)', 'Jumlah': props.monthlyRecap?.keluar_dikeluarkan ?? 0 },
    { 'Keterangan': 'Total Siswa Aktif Saat Ini', 'Jumlah': props.monthlyRecap?.total_siswa_aktif ?? 0 },
  ];

  const wb = XLSX.utils.book_new();
  const wsSummary = XLSX.utils.json_to_sheet(summaryRows);
  const wsDetail = XLSX.utils.json_to_sheet(rows.length ? rows : [{ 'Info': 'Tidak ada mutasi pada bulan ini' }]);
  XLSX.utils.book_append_sheet(wb, wsSummary, 'Ringkasan Bulanan');
  XLSX.utils.book_append_sheet(wb, wsDetail, 'Detail Masuk & Keluar');

  const safeLabel = activeMonthLabel.value.replace(/[^a-zA-Z0-9]+/g, '_');
  XLSX.writeFile(wb, `Rekap_Mutasi_Siswa_${safeLabel}.xlsx`);
};

// ---- Import Excel ----
const selectedFile = ref(null);
const isUploading = ref(false);
const showPreview = ref(false);
const previewData = ref([]);
const isConfirming = ref(false);

const hasErrors = computed(() => previewData.value.some((row) => row.status === 'ERROR'));

const downloadTemplate = () => {
  const ws = XLSX.utils.aoa_to_sheet([
    ['NIS', 'NISN', 'Nama Siswa', 'Nama Kelas'],
    ['20261001', '0012345678', 'Ahmad Budi Santoso', props.classes?.[0]?.nama_kelas || 'X TJKT 1'],
  ]);
  const wb = XLSX.utils.book_new();
  XLSX.utils.book_append_sheet(wb, ws, 'Template Siswa');
  XLSX.writeFile(wb, 'Template_Import_Siswa.xlsx');
};

const handleFileUpload = (e) => {
  const file = e.target.files[0];
  if (!file) return;
  selectedFile.value = file;
};

const submitImport = () => {
  if (!selectedFile.value) return;
  isUploading.value = true;

  const reader = new FileReader();
  reader.onload = async (e) => {
    try {
      const data = new Uint8Array(e.target.result);
      const workbook = XLSX.read(data, { type: 'array' });
      const worksheet = workbook.Sheets[workbook.SheetNames[0]];
      const csv = XLSX.utils.sheet_to_csv(worksheet);
      const blob = new Blob([csv], { type: 'text/csv' });
      const fileToUpload = new File([blob], 'converted.csv', { type: 'text/csv' });

      const formData = new FormData();
      formData.append('file', fileToUpload);

      const response = await axios.post('/admin/siswa/import', formData, {
        headers: { 'Content-Type': 'multipart/form-data' },
      });

      isUploading.value = false;
      if (response.data.success) {
        previewData.value = response.data.preview_data;
        showPreview.value = true;
      }
    } catch (err) {
      isUploading.value = false;
      window.dispatchEvent(new CustomEvent('toast', { detail: { message: 'Gagal memproses file. Pastikan format benar.', type: 'error' } }));
    }
  };
  reader.readAsArrayBuffer(selectedFile.value);
};

const revalidateRow = (idx) => {
  const row = previewData.value[idx];
  if (!row) return;
  let errorMsg = [];
  let isError = false;
  if (!row.nisn) { isError = true; errorMsg.push('NISN kosong'); }
  if (!row.nis) { isError = true; errorMsg.push('NIS kosong'); }
  if (row.nisn && previewData.value.some((r, i) => i !== idx && r.nisn === row.nisn)) {
    isError = true; errorMsg.push('NISN duplikat');
  }
  if (row.nis && previewData.value.some((r, i) => i !== idx && r.nis === row.nis)) {
    isError = true; errorMsg.push('NIS duplikat');
  }
  row.status = isError ? 'ERROR' : 'VALID';
  row.error_msg = errorMsg.join(', ');
};

const confirmImport = () => {
  if (hasErrors.value) return;
  isConfirming.value = true;
  router.post('/admin/siswa/import-confirm', { students: previewData.value }, {
    preserveState: true,
    preserveScroll: true,
    onSuccess: () => {
      showPreview.value = false;
      selectedFile.value = null;
    },
    onFinish: () => { isConfirming.value = false; },
  });
};

const applyFilter = () => {
  router.get('/admin/siswa', {
    id_kelas: filterKelas.value,
    bulan: rekapMonth.value,
    tahun: rekapYear.value,
  }, { preserveState: true, preserveScroll: true });
};

watch(() => props.filters, (newFilters) => {
  if (!newFilters) return;
  if (newFilters.id_kelas !== undefined) filterKelas.value = newFilters.id_kelas || '';
  if (newFilters.bulan) rekapMonth.value = Number(newFilters.bulan);
  if (newFilters.tahun) rekapYear.value = Number(newFilters.tahun);
}, { deep: true });
</script>

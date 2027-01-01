<template>
  <Head title="Perangkat Pembelajaran & Penilaian CP–TP" />

  <AppLayout
    title="Perangkat Pembelajaran & Penilaian CP–TP"
    subtitle="Susun CP, Materi, TP (+ KKTP), serta urutan Tugas & Ulangan Harian dalam satu alur sederhana"
  >
    <div class="space-y-6">
      <!-- FILTER KONTEKS MAPEL, KELAS SASARAN & PERIODE -->
      <div class="rounded-2xl border border-slate-200 p-4 sm:p-5" style="background: var(--card)">
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 items-end">
          <div>
            <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">Mata Pelajaran Diampu</label>
            <select v-model="ctx.id_mapel" @change="onMapelChange" class="w-full bg-slate-100 border border-slate-200 rounded-xl px-3 py-2.5 text-sm text-slate-900 font-semibold outline-none focus:border-indigo-500">
              <option v-for="s in subjects" :key="s.id_mapel" :value="s.id_mapel">
                {{ s.nama_mapel }} (KKM {{ s.kkm }})
              </option>
            </select>
          </div>

          <div>
            <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">Kelas Sasaran Aktif</label>
            <select v-model="ctx.id_kelas" @change="reloadContext" class="w-full bg-slate-100 border border-slate-200 rounded-xl px-3 py-2.5 text-sm text-slate-900 font-semibold outline-none focus:border-indigo-500">
              <option v-for="c in activeSubjectClasses" :key="c.id_kelas" :value="c.id_kelas">
                {{ c.nama_kelas }}
              </option>
            </select>
          </div>

          <div>
            <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">Tahun Ajaran</label>
            <input v-model="ctx.academic_year" @change="reloadContext" type="text" class="w-full bg-slate-100 border border-slate-200 rounded-xl px-3 py-2.5 text-sm text-slate-900 outline-none focus:border-indigo-500" />
          </div>

          <div>
            <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">Semester</label>
            <select v-model="ctx.semester" @change="reloadContext" class="w-full bg-slate-100 border border-slate-200 rounded-xl px-3 py-2.5 text-sm text-slate-900 outline-none focus:border-indigo-500">
              <option value="GANJIL">Semester Ganjil</option>
              <option value="GENAP">Semester Genap</option>
            </select>
          </div>
        </div>

        <!-- Tab Navigasi Halaman Perangkat -->
        <div class="mt-4 pt-4 border-t border-slate-200 flex flex-wrap items-center justify-between gap-3">
          <div class="flex flex-wrap gap-2">
            <button
              type="button"
              @click="activeView = 'perangkat'"
              :class="viewBtnClass('perangkat')"
            >
              📚 Susun CP, Materi &amp; Urutan TP ({{ cps.length }} CP)
            </button>
            <button
              type="button"
              @click="activeView = 'preview'"
              :class="viewBtnClass('preview')"
            >
              👁️ Pratinjau Tampilan Siswa
            </button>
            <button
              type="button"
              @click="activeView = 'rekap'"
              :class="viewBtnClass('rekap')"
            >
              📊 Rekap Nilai per TP ({{ tpMatrix?.tps?.length || 0 }} TP)
            </button>
          </div>

          <div v-if="selectedMapelId" class="flex flex-wrap gap-2">
            <button
              v-if="allTpsFlat.length >= 2 && selectedKelasId"
              type="button"
              @click="openCrossTpModal()"
              class="px-3.5 py-2 rounded-xl text-xs font-bold bg-amber-500/15 text-amber-500 border border-amber-500/30 hover:bg-amber-500/25 transition-colors cursor-pointer"
            >
              🎯 + Ulangan Harian Lintas TP
            </button>
            <button
              v-if="allowGlobalCpTpEdit"
              type="button"
              @click="downloadTemplateExcel"
              class="px-3.5 py-2 rounded-xl text-xs font-bold bg-slate-100 border border-slate-200 text-slate-700 hover:bg-slate-200 cursor-pointer"
            >
              📄 Download Format Excel
            </button>
            <label
              v-if="canAddCp"
              class="px-3.5 py-2 rounded-xl text-xs font-bold bg-emerald-600 hover:bg-emerald-500 text-white shadow-sm transition-all cursor-pointer inline-flex items-center gap-1.5"
            >
              <span>Import Excel CP–TP</span>
              <input type="file" accept=".xlsx,.xls,.csv" class="hidden" @change="handleImportCpTp" />
            </label>
            <button
              v-if="canAddCp"
              type="button"
              @click="openCpModal()"
              class="px-4 py-2 rounded-xl text-xs font-bold bg-indigo-600 hover:bg-indigo-500 text-white shadow-md shadow-indigo-500/20 transition-all cursor-pointer"
            >
              + Tambah Elemen
            </button>
          </div>
        </div>

        <!-- Banner Status Momen & Mode Penyusunan CP -->
        <div
          v-if="selectedMapelId"
          class="mt-4 rounded-xl border px-4 py-3 flex flex-col sm:flex-row sm:items-center justify-between gap-2 text-xs"
          :class="canAddCp ? 'bg-amber-500/10 border-amber-500/30 text-amber-700' : 'bg-slate-100 border-slate-200 text-slate-600'"
        >
          <div>
            <strong v-if="guruCpEditMode === 'COLLABORATIVE'">Mode Kolaborasi CP–TP Aktif (Semua Pengampu Mapel)</strong>
            <strong v-else-if="guruCpEditMode === 'OWN_ONLY'">Mode Tambah Elemen CP Pribadi Aktif</strong>
            <strong v-else>Kerangka CP, Elemen &amp; TP Global Dikunci oleh Admin Kurikulum</strong>
            <span class="block text-[11px] mt-0.5 opacity-90">
              <template v-if="guruCpEditMode === 'COLLABORATIVE'">
                Seluruh guru pengampu mapel ini dapat menyusun/mengimpor kerangka CP–TP bersama{{ globalCpTpDeadline ? ` (Batas: ${globalCpTpDeadline})` : '' }}. Setiap perubahan mencatat nama guru.
              </template>
              <template v-else-if="guruCpEditMode === 'OWN_ONLY'">
                Anda dapat menambah Elemen CP baru dan mengubah Elemen CP buatan Anda sendiri (bersifat privat di akun Anda), serta tetap bebas menambah TP, Materi, &amp; Tugas.
              </template>
              <template v-else>
                Kerangka CP–TP sudah baku. Anda tetap bebas menambah <strong>TP</strong>, mengunggah <strong>Materi Ajar</strong>, &amp; mengelola <strong>Tugas/Ulangan</strong> untuk kelas Anda sendiri.
              </template>
            </span>
          </div>
        </div>

        <!-- Langkah 1: Rumusan CP Umum Fase (dilipat otomatis bila sudah terisi) -->
        <div v-if="selectedMapelId" class="mt-3 rounded-xl border border-slate-200 bg-slate-100 p-3.5">
          <div class="flex items-center justify-between gap-2 flex-wrap">
            <div class="flex items-center gap-2 flex-wrap">
              <span class="text-[11px] font-black uppercase tracking-wider text-indigo-400">1️⃣ CP Umum Fase</span>
              <span
                class="px-2 py-0.5 rounded-full text-[10px] font-bold"
                :class="cpFaseText ? 'bg-emerald-500/15 text-emerald-500' : 'bg-amber-500/15 text-amber-500'"
              >
                {{ cpFaseText ? '✓ Terisi' : 'Belum diisi' }}
              </span>
            </div>
            <div class="flex items-center gap-2">
              <button
                type="button"
                @click="showCpFaseBox = !showCpFaseBox"
                class="px-2.5 py-1 rounded-lg text-[11px] font-bold bg-[#ffffff] border border-slate-200 text-slate-700 hover:bg-slate-200 cursor-pointer"
              >
                {{ showCpFaseBox ? 'Sembunyikan ▲' : 'Lihat / Edit ▼' }}
              </button>
              <button
                v-if="allowGlobalCpTpEdit && showCpFaseBox"
                type="button"
                @click="saveCpFase"
                class="px-2.5 py-1 rounded-lg text-[11px] font-bold bg-indigo-600 text-white hover:bg-indigo-500 cursor-pointer"
              >
                Simpan CP
              </button>
            </div>
          </div>
          <div v-if="showCpFaseBox" class="mt-2.5">
            <textarea
              v-if="allowGlobalCpTpEdit"
              v-model="cpFaseText"
              rows="2"
              placeholder="Tuliskan rumusan CP Umum Fase mata pelajaran ini di atas daftar Elemen..."
              class="w-full bg-[#ffffff] border border-slate-200 rounded-lg px-3 py-2 text-xs text-slate-900"
            ></textarea>
            <p v-else class="text-xs text-slate-600 whitespace-pre-line">
              {{ cpFaseText || 'Belum ada rumusan CP Umum Fase.' }}
            </p>
          </div>
        </div>
      </div>

      <div v-if="!subjects.length" class="rounded-2xl border border-slate-200 p-12 text-center text-slate-500" style="background: var(--card)">
        Anda belum memiliki alokasi mata pelajaran &amp; kelas aktif. Hubungi Admin Kurikulum untuk pengaturan alokasi mengajar.
      </div>

      <!-- =========================================================================
           VIEW 1: SUSUN CP -> MATERI + TP -> URUTAN TUGAS / ULANGAN HARIAN
           ========================================================================= -->
      <div v-else-if="activeView === 'perangkat'" class="space-y-6">
        <div v-if="cps.length === 0" class="rounded-2xl border border-dashed border-slate-200 p-10 text-center space-y-3" style="background: var(--card)">
          <div class="text-4xl">🧭</div>
          <h3 class="text-base font-bold text-slate-900">Belum Ada Elemen pada CP Mapel Ini</h3>
          <p class="text-xs text-slate-500 max-w-lg mx-auto">
            Pastikan <strong>CP Umum Fase</strong> di atas sudah diisi, lalu tambahkan <strong>Elemen</strong>, unggah <strong>Materi</strong>, dan buat <strong>TP</strong> beserta urutan tugasnya.
          </p>
          <button v-if="canAddCp" type="button" @click="openCpModal()" class="px-5 py-2.5 rounded-xl text-xs font-bold bg-indigo-600 hover:bg-indigo-500 text-white cursor-pointer">
            + Tambah Elemen Pertama
          </button>
        </div>

        <!-- Daftar Kartu CP -->
        <div v-for="cp in cps" :key="cp.id_cp" class="rounded-2xl border border-slate-200 overflow-hidden shadow-sm" style="background: var(--card)">
          <!-- Header CP -->
          <div class="p-5 border-b border-slate-200 bg-slate-100 flex flex-col sm:flex-row sm:items-start justify-between gap-4">
            <div class="space-y-1.5">
              <div class="flex flex-wrap items-center gap-2">
                <span class="px-2.5 py-0.5 rounded-lg text-xs font-black bg-indigo-600 text-white font-mono">{{ cp.kode_cp }}</span>
                <span v-if="cp.fase" class="px-2 py-0.5 rounded-md text-[11px] font-bold bg-indigo-500/15 text-indigo-400 border border-indigo-500/25">Fase {{ cp.fase }}</span>
                <span v-if="isTeamTeaching && cp.is_locked_by_other" class="px-2 py-0.5 rounded-md text-[11px] font-bold bg-slate-200 text-slate-700">
                  🔒 Diampu oleh {{ cp.owner_guru_name }} ({{ activeClassName }})
                </span>
                <span v-else-if="isTeamTeaching && cp.is_owned_by_me" class="px-2 py-0.5 rounded-md text-[11px] font-bold bg-emerald-500/15 text-emerald-600">
                  ✓ Anda Ampu di {{ activeClassName }}
                </span>
                <span v-if="cp.sumber_acuan" class="text-[11px] text-slate-500">Acuan: {{ cp.sumber_acuan }}</span>
              </div>
              <h3 class="text-base font-bold text-slate-900">{{ cp.elemen || cp.judul_cp }}</h3>
              <p class="text-xs text-slate-600 leading-relaxed whitespace-pre-line">{{ cp.deskripsi_cp }}</p>
              <div v-if="cp.creator_name || cp.last_editor_name" class="text-[11px] text-slate-500">
                <span>Pembuat: <strong class="text-slate-700">{{ cp.creator_name || '-' }}</strong></span>
                <span v-if="cp.last_editor_name"> • Diubah terakhir: <strong class="text-slate-700">{{ cp.last_editor_name }}</strong></span>
                <span v-if="!cp.is_global" class="ml-1.5 px-1.5 py-0.5 rounded bg-amber-500/10 text-amber-700 border border-amber-500/25 text-[10px] font-semibold">Privat Anda</span>
              </div>
            </div>

            <div class="flex flex-wrap items-center gap-2 shrink-0">
              <button
                v-if="isTeamTeaching && ctx.id_kelas && !cp.is_owned_by_me && !cp.is_locked_by_other"
                type="button"
                @click="claimCp(cp)"
                class="px-3 py-1.5 rounded-lg text-xs font-bold bg-indigo-600 hover:bg-indigo-500 text-white cursor-pointer"
              >
                ✋ Ambil Elemen Ini
              </button>
              <button
                v-if="isTeamTeaching && ctx.id_kelas && cp.can_release"
                type="button"
                @click="releaseCp(cp)"
                class="px-2.5 py-1.5 rounded-lg text-xs font-bold bg-rose-500/10 text-rose-500 border border-rose-500/20 hover:bg-rose-500/20 cursor-pointer"
              >
                Lepas Klaim
              </button>
              <button v-if="!cp.is_locked_by_other" type="button" @click="openMaterialModal(cp)" class="px-3 py-1.5 rounded-lg text-xs font-bold bg-sky-500/15 text-sky-500 border border-sky-500/30 hover:bg-sky-500/25 cursor-pointer">
                📖 + Materi
              </button>
              <button v-if="!cp.is_locked_by_other" type="button" @click="openTpModal(cp)" class="px-3 py-1.5 rounded-lg text-xs font-bold bg-emerald-600 hover:bg-emerald-500 text-white cursor-pointer">
                🎯 + Tambah Topik (TP)
              </button>
              <button v-if="cp.can_edit_cp" type="button" @click="openCpModal(cp)" class="px-2.5 py-1.5 rounded-lg text-xs font-bold bg-slate-100 border border-slate-200 text-slate-700 hover:text-slate-900 cursor-pointer">
                Edit
              </button>
              <button v-if="cp.can_delete_cp" type="button" @click="deleteCp(cp)" class="px-2.5 py-1.5 rounded-lg text-xs font-bold bg-rose-500/10 border border-rose-500/20 text-rose-500 hover:bg-rose-500/20 cursor-pointer">
                Hapus
              </button>
            </div>
          </div>

          <div class="p-5 space-y-6">
            <!-- Bagian Materi CP -->
            <div class="space-y-2.5">
              <div class="flex items-center justify-between">
                <h4 class="text-xs font-extrabold text-slate-600 uppercase tracking-wider">📖 Materi Pembelajaran CP ({{ cp.materials.length }})</h4>
              </div>

              <div v-if="cp.materials.length === 0" class="text-xs text-slate-500 italic bg-slate-100 px-4 py-3 rounded-xl border border-slate-200">
                Belum ada bahan ajar/materi pada CP ini. Materi yang ditambahkan dapat langsung dibaca siswa tanpa menunggu tugas selesai.
              </div>

              <div v-else class="grid grid-cols-1 md:grid-cols-2 gap-3">
                <div v-for="mat in cp.materials" :key="mat.id_cp_material" class="p-3.5 rounded-xl bg-slate-100 border border-slate-200 flex items-start justify-between gap-3">
                  <div class="min-w-0 space-y-1">
                    <div class="text-sm font-bold text-slate-900 truncate">📄 {{ mat.judul_materi }}</div>
                    <p v-if="mat.ringkasan" class="text-xs text-slate-600 line-clamp-2">{{ mat.ringkasan }}</p>
                    <div class="flex flex-wrap items-center gap-3 pt-1 text-[11px]">
                      <a v-if="mat.tautan_url" :href="mat.tautan_url" target="_blank" rel="noopener" class="text-indigo-500 font-semibold hover:underline">
                        🔗 Buka Tautan Materi
                      </a>
                      <a v-if="mat.has_file" :href="`/guru/perangkat-pembelajaran/materi/${mat.id_cp_material}/download`" class="text-emerald-500 font-semibold hover:underline">
                        ⬇️ {{ mat.file_name }}
                      </a>
                    </div>
                  </div>
                  <button type="button" @click="deleteMaterial(mat)" class="text-xs text-rose-400 hover:text-rose-500 px-2 py-1 cursor-pointer" title="Hapus Materi">✕</button>
                </div>
              </div>
            </div>

            <!-- Bagian Daftar TP & Slot Kegiatan Berurutan -->
            <div class="space-y-4">
              <h4 class="text-xs font-extrabold text-slate-600 uppercase tracking-wider">🎯 Tujuan Pembelajaran (TP) &amp; Urutan Penilaian ({{ cp.tps.length }})</h4>

              <div v-if="cp.tps.length === 0" class="text-xs text-slate-500 italic bg-slate-100 px-4 py-3 rounded-xl border border-slate-200">
                Belum ada TP di bawah CP ini. Klik <strong>+ Tambah TP</strong> untuk membuat TP dan slot penilaian berurutannya.
              </div>

              <div v-for="tp in cp.tps" :key="tp.id_tp" class="rounded-xl border border-slate-200 p-4 space-y-4 bg-slate-100">
                <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-3">
                  <div class="space-y-1.5">
                    <div class="flex flex-wrap items-center gap-2">
                      <span class="px-2 py-0.5 rounded-md text-xs font-black bg-emerald-500/15 text-emerald-500 border border-emerald-500/30 font-mono">
                        {{ tp.kode_tp }}
                      </span>
                      <span class="px-2 py-0.5 rounded-md text-[11px] font-bold bg-slate-100 border border-slate-200 text-slate-700">
                        Target Sumatif: {{ tp.target_penilaian_sumatif }} Penilaian
                      </span>
                      <span v-if="tp.batas_kktp" class="px-2 py-0.5 rounded-md text-[11px] font-bold bg-indigo-500/10 text-indigo-400 border border-indigo-500/20">
                        Batas KKTP: {{ tp.batas_kktp }}
                      </span>
                    </div>
                    <div class="text-sm font-bold text-slate-900">{{ tp.deskripsi_tp }}</div>
                    <div v-if="tp.kriteria_ketercapaian" class="text-xs text-slate-600 bg-slate-100 px-3 py-2 rounded-lg border border-slate-200">
                      <strong class="text-slate-800">Indikator / Kriteria Ketercapaian (KKTP):</strong> {{ tp.kriteria_ketercapaian }}
                    </div>

                    <!-- Indikator 3 Syarat Ketuntasan TP & Gate Lanjut TP -->
                    <div v-if="tp.teacher_progress" class="flex flex-wrap items-center gap-2 pt-1 tabular-nums">
                      <span
                        class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-md text-[11px] font-semibold border"
                        :class="tp.teacher_progress.has_material ? 'bg-emerald-500/10 text-emerald-700 border-emerald-500/30' : 'bg-slate-200/70 text-slate-600 border-slate-300'"
                      >
                        <svg class="w-3.5 h-3.5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                          <path v-if="tp.teacher_progress.has_material" stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                          <circle v-else cx="12" cy="12" r="5" />
                        </svg>
                        Materi: {{ tp.teacher_progress.material_count }}
                      </span>
                      <span
                        class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-md text-[11px] font-semibold border"
                        :class="tp.teacher_progress.has_meeting ? 'bg-emerald-500/10 text-emerald-700 border-emerald-500/30' : 'bg-slate-200/70 text-slate-600 border-slate-300'"
                      >
                        <svg class="w-3.5 h-3.5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                          <path v-if="tp.teacher_progress.has_meeting" stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                          <circle v-else cx="12" cy="12" r="5" />
                        </svg>
                        Pertemuan KBM: {{ tp.teacher_progress.meeting_count }}
                      </span>
                      <span
                        class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-md text-[11px] font-semibold border"
                        :class="tp.teacher_progress.has_grading ? 'bg-emerald-500/10 text-emerald-700 border-emerald-500/30' : 'bg-slate-200/70 text-slate-600 border-slate-300'"
                      >
                        <svg class="w-3.5 h-3.5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                          <path v-if="tp.teacher_progress.has_grading" stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                          <circle v-else cx="12" cy="12" r="5" />
                        </svg>
                        Penilaian Siswa: {{ tp.teacher_progress.graded_count }}
                      </span>
                      <span
                        class="px-2 py-0.5 rounded-md text-[11px] font-bold border"
                        :class="tp.teacher_progress.is_complete ? 'bg-emerald-600 text-white border-emerald-600' : 'bg-amber-500/10 text-amber-700 border-amber-500/30'"
                      >
                        {{ tp.teacher_progress.is_complete ? 'TP Tuntas (3/3)' : `Progres TP: ${tp.teacher_progress.criteria_done}/3` }}
                      </span>
                    </div>
                    <div
                      v-if="tp.teacher_progress && !tp.teacher_progress.gate_unlocked"
                      class="flex items-start gap-2 text-xs text-amber-800 bg-amber-500/10 border border-amber-500/30 rounded-lg px-3 py-2"
                    >
                      <svg class="w-4 h-4 shrink-0 mt-0.5 text-amber-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75">
                        <rect x="3" y="11" width="18" height="11" rx="2" ry="2" />
                        <path d="M7 11V7a5 5 0 0 1 10 0v4" />
                      </svg>
                      <span>{{ tp.teacher_progress.gate_reason }} (Anda tetap dapat menyusun Draft atau mengunggah materi.)</span>
                    </div>
                  </div>

                  <div class="flex flex-wrap items-center gap-2 shrink-0">
                    <button
                      v-if="!cp.is_locked_by_other"
                      type="button"
                      @click="openMaterialModal(cp, tp)"
                      class="px-2.5 py-1.5 rounded-lg text-xs font-bold bg-sky-500/15 text-sky-600 border border-sky-500/30 hover:bg-sky-500/25 cursor-pointer"
                    >
                      📄 + Materi
                    </button>
                    <button
                      v-if="!cp.is_locked_by_other"
                      type="button"
                      @click="openQuickTaskModal(cp, tp)"
                      class="px-3 py-1.5 rounded-lg text-xs font-bold bg-emerald-600 hover:bg-emerald-500 text-white cursor-pointer"
                    >
                      📝 + Buat Tugas
                    </button>
                    <button
                      v-if="!cp.is_locked_by_other"
                      type="button"
                      @click="openSlotsModal(cp, tp)"
                      class="px-2.5 py-1.5 rounded-lg text-xs font-bold bg-[#ffffff] border border-slate-200 text-slate-700 hover:bg-slate-200 cursor-pointer"
                    >
                      ⚙️ Rencana ({{ tp.slots.length }})
                    </button>
                    <button v-if="tp.can_edit" type="button" @click="openTpModal(cp, tp)" class="px-2.5 py-1.5 rounded-lg text-xs font-bold bg-slate-100 border border-slate-200 text-slate-700 cursor-pointer">
                      ✏️
                    </button>
                    <button v-if="tp.can_edit" type="button" @click="deleteTp(tp)" class="px-2.5 py-1.5 rounded-lg text-xs font-bold bg-rose-500/10 border border-rose-500/20 text-rose-400 cursor-pointer">
                      🗑️
                    </button>
                  </div>
                </div>

                <!-- Materi Ajar Khusus TP Ini -->
                <div v-if="tpLinkedMaterials(cp, tp).length" class="flex flex-wrap gap-2">
                  <div v-for="mat in tpLinkedMaterials(cp, tp)" :key="'tpmat-'+mat.id_cp_material" class="px-3 py-1.5 rounded-lg bg-[#ffffff] border border-slate-200 text-xs flex items-center gap-2">
                    <span>📄 <strong>{{ mat.judul_materi }}</strong></span>
                    <a v-if="mat.tautan_url" :href="mat.tautan_url" target="_blank" rel="noopener" class="text-indigo-500 font-semibold hover:underline">🔗 Link</a>
                    <a v-if="mat.has_file" :href="`/guru/perangkat-pembelajaran/materi/${mat.id_cp_material}/download`" class="text-emerald-600 font-semibold hover:underline">⬇️ File</a>
                  </div>
                </div>

                <!-- Rantai Urutan Slot di dalam TP untuk Kelas Sasaran Aktif -->
                <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                  <div
                    v-for="slot in tp.slots"
                    :key="slot.id_slot"
                    class="rounded-xl border p-3.5 flex flex-col justify-between gap-3 transition-all"
                    :class="slot.active_class_assignment?.status === 'AKTIF' ? 'border-emerald-500/40 bg-emerald-500/5' : 'border-slate-200 bg-[#ffffff]'"
                  >
                    <div class="space-y-1.5">
                      <div class="flex items-center justify-between gap-2 flex-wrap">
                        <span class="text-[11px] font-black font-mono px-2 py-0.5 rounded bg-slate-100 border border-slate-200 text-slate-800">
                          #{{ slot.urutan }}
                        </span>
                        <div class="flex items-center gap-1 flex-wrap">
                          <span
                            class="px-2 py-0.5 rounded text-[10px] font-extrabold"
                            :class="slot.fungsi_asesmen === 'SUMATIF' ? 'bg-indigo-500/15 text-indigo-500 border border-indigo-500/30' : 'bg-amber-500/15 text-amber-500 border border-amber-500/30'"
                          >
                            {{ slot.fungsi_asesmen === 'SUMATIF' ? 'SUMATIF TP' : 'LATIHAN FORMATIF (0%)' }}
                          </span>
                          <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-slate-100 text-slate-600 border border-slate-200">
                            {{ labelJenis(slot.jenis_kegiatan) }}
                          </span>
                        </div>
                      </div>

                      <div class="text-sm font-bold text-slate-900">{{ slot.judul }}</div>
                      <p v-if="slot.instruksi" class="text-xs text-slate-600 line-clamp-2">{{ slot.instruksi }}</p>

                      <div class="text-[11px] text-slate-500 space-y-0.5 pt-1">
                        <div>Bukti: <strong>{{ labelBukti(slot.bentuk_bukti) }}</strong></div>
                        <div v-if="slot.urutan > 1 && slot.wajib_urut" class="text-indigo-400 font-semibold">
                          🔒 Terbuka setelah #{{ slot.urutan - 1 }} dikumpulkan
                        </div>
                        <div v-if="slot.active_class_assignment?.has_deadline && slot.active_class_assignment?.deadline_display">
                          ⏰ Deadline {{ activeClassName }}: {{ slot.active_class_assignment.deadline_display }}
                        </div>
                      </div>
                    </div>

                    <!-- Status & Tombol Nilai pada Kelas Sasaran -->
                    <div class="pt-2.5 border-t border-slate-200 flex items-center justify-between gap-2">
                      <span
                        class="px-2 py-0.5 rounded text-[10px] font-extrabold"
                        :class="statusBadgeClass(slot.active_class_assignment?.status || 'BELUM_ADA')"
                      >
                        {{ slot.active_class_assignment?.status || 'BELUM DIPUBLIKASIKAN' }}
                      </span>

                      <button
                        v-if="slot.active_class_assignment"
                        type="button"
                        @click="openGradingDrawer(slot.active_class_assignment.id_tugas)"
                        class="px-2.5 py-1 rounded-lg text-xs font-bold bg-indigo-600 hover:bg-indigo-500 text-white cursor-pointer"
                      >
                        📝 Nilai ({{ slot.active_class_assignment.graded_count }}/{{ slot.active_class_assignment.submitted_count }} kumpul)
                      </button>
                      <button
                        v-else
                        type="button"
                        @click="openSlotsModal(cp, tp)"
                        class="px-2.5 py-1 rounded-lg text-[11px] font-bold bg-slate-100 border border-slate-200 text-indigo-500 hover:bg-indigo-500/10 cursor-pointer"
                      >
                        Publikasikan →
                      </button>
                    </div>
                  </div>
                </div>
              </div>
            </div>
          </div>
        </div>

        <!-- Bagian Ulangan Harian Gabungan Beberapa TP (Lintas TP) -->
        <div v-if="crossTpAssignments.length > 0" class="rounded-2xl border border-amber-500/30 p-5 space-y-4" style="background: var(--card)">
          <div class="flex items-center justify-between">
            <div>
              <h3 class="text-sm font-bold text-slate-900">🎯 Ulangan Harian Gabungan Beberapa TP (Sumatif Lingkup Materi Lintas TP)</h3>
              <p class="text-xs text-slate-500">Skor siswa disimpan per TP yang diukur sehingga masuk ke rata-rata masing-masing TP tanpa hitung ganda.</p>
            </div>
            <button type="button" @click="openCrossTpModal()" class="px-3 py-1.5 rounded-lg text-xs font-bold bg-amber-500/15 text-amber-500 border border-amber-500/30 cursor-pointer">
              + Tambah UH Lintas TP
            </button>
          </div>

          <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
            <div v-for="uh in crossTpAssignments" :key="uh.id_tugas" class="p-4 rounded-xl bg-slate-100 border border-slate-200 flex items-start justify-between gap-3">
              <div class="space-y-1.5">
                <div class="flex items-center gap-2 flex-wrap">
                  <span :class="statusBadgeClass(uh.status)" class="px-2 py-0.5 rounded text-[10px] font-extrabold">{{ uh.status }}</span>
                  <span class="text-[10px] font-bold text-amber-500 uppercase">{{ labelBukti(uh.bentuk_bukti) }}</span>
                </div>
                <div class="text-sm font-bold text-slate-900">{{ uh.judul }}</div>
                <div class="flex flex-wrap gap-1">
                  <span v-for="t in uh.mapped_tps" :key="t.id_tp" class="px-2 py-0.5 rounded text-[10px] font-mono bg-[#ffffff] border border-slate-200 text-indigo-500 font-bold">
                    {{ t.kode_tp }}
                  </span>
                </div>
              </div>
              <div class="flex flex-col gap-1.5 shrink-0">
                <button type="button" @click="openGradingDrawer(uh.id_tugas)" class="px-3 py-1.5 rounded-lg text-xs font-bold bg-indigo-600 text-white cursor-pointer">
                  📝 Nilai per TP ({{ uh.graded_count }})
                </button>
                <button type="button" @click="openCrossTpModal(uh)" class="px-3 py-1 rounded-lg text-[11px] font-bold bg-[#ffffff] border border-slate-200 text-slate-700 cursor-pointer">
                  ✏️ Edit
                </button>
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- =========================================================================
           VIEW 2: PRATINJAU TAMPILAN SISWA (ALUR BERURUTAN)
           ========================================================================= -->
      <div v-else-if="activeView === 'preview'" class="space-y-5">
        <div class="rounded-2xl border border-indigo-500/30 bg-indigo-500/5 p-4 flex items-center justify-between flex-wrap gap-3">
          <div>
            <div class="text-sm font-bold text-slate-900">👁️ Simulasi Tampilan Siswa — Kelas {{ activeClassName }}</div>
            <p class="text-xs text-slate-600">Hanya kegiatan berstatus <strong>AKTIF / SELESAI / DITUTUP</strong> yang tampil di akun siswa. Slot berstatus <strong>DRAFT</strong> tidak terlihat oleh siswa.</p>
          </div>
        </div>

        <div v-for="cp in cps" :key="'prev-' + cp.id_cp" class="rounded-2xl border border-slate-200 p-5 space-y-4" style="background: var(--card)">
          <div>
            <span class="text-xs font-mono font-bold text-indigo-500">{{ cp.kode_cp }}</span>
            <h3 class="text-base font-bold text-slate-900">{{ cp.judul_cp }}</h3>
            <p class="text-xs text-slate-600 mt-1">{{ cp.deskripsi_cp }}</p>
          </div>

          <div v-if="cp.materials.length" class="flex flex-wrap gap-2">
            <span v-for="m in cp.materials" :key="m.id_cp_material" class="px-3 py-1.5 rounded-xl bg-sky-500/10 border border-sky-500/20 text-xs font-semibold text-sky-500">
              📖 Materi: {{ m.judul_materi }} (Langsung Terbuka)
            </span>
          </div>

          <div v-for="tp in cp.tps" :key="'prev-tp-' + tp.id_tp" class="p-4 rounded-xl bg-slate-100 border border-slate-200 space-y-3">
            <div class="font-bold text-sm text-slate-900">{{ tp.kode_tp }} — {{ tp.deskripsi_tp }}</div>
            <div class="space-y-2">
              <div
                v-for="slot in visiblePreviewSlots(tp.slots)"
                :key="'prev-s-' + slot.id_slot"
                class="p-3 rounded-xl border flex items-center justify-between gap-3"
                :class="'border-slate-200 bg-[#ffffff]'"
              >
                <div class="flex items-center gap-3">
                  <span class="w-7 h-7 rounded-lg flex items-center justify-center text-xs font-black" :class="slot.urutan === 1 ? 'bg-emerald-500/20 text-emerald-500' : 'bg-amber-500/20 text-amber-500'">
                    {{ slot.urutan === 1 ? '1' : '🔒' }}
                  </span>
                  <div>
                    <div class="text-xs font-bold text-slate-900">
                      {{ slot.judul }}
                      <span class="ml-1 text-[10px] font-normal text-slate-500">({{ slot.fungsi_asesmen === 'SUMATIF' ? 'Penilaian Sumatif' : 'Latihan Formatif 0%' }})</span>
                    </div>
                    <div class="text-[11px] text-slate-500">
                      <template v-if="slot.urutan === 1 || !slot.wajib_urut">
                        🟢 Terbuka begitu siswa membuka halaman tugas
                      </template>
                      <template v-else>
                        🔒 Terkunci sampai siswa mengumpulkan kegiatan #{{ slot.urutan - 1 }} (tanpa menunggu dinilai guru)
                      </template>
                    </div>
                  </div>
                </div>
                <span class="text-[10px] font-bold px-2 py-0.5 rounded" :class="statusBadgeClass(slot.active_class_assignment.status)">
                  {{ slot.active_class_assignment.status }}
                </span>
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- =========================================================================
           VIEW 3: REKAP NILAI PER TP & CAPAIAN KELAS (TANPA HITUNG GANDA)
           ========================================================================= -->
      <div v-else-if="activeView === 'rekap'" class="rounded-2xl border border-slate-200 overflow-hidden" style="background: var(--card)">
        <div class="p-5 border-b border-slate-200 flex flex-wrap items-center justify-between gap-3">
          <div>
            <h3 class="text-base font-bold text-slate-900">📊 Rekap Rata-Rata Sumatif per TP — Kelas {{ activeClassName }}</h3>
            <p class="text-xs text-slate-500">
              Nilai TP = rata-rata bukti <strong>SUMATIF</strong> sah tanpa bobot tugas. Latihan <strong>FORMATIF</strong> tidak masuk pembilang/penyebut nilai akademik. Nilai kosong tidak dianggap 0.
            </p>
          </div>
          <div class="flex flex-wrap items-center gap-2">
            <span class="px-3 py-1 rounded-full text-xs font-bold bg-indigo-500/15 text-indigo-500 border border-indigo-500/25">
              Kebijakan Remedial: {{ tpMatrix?.remedial_policy || 'BATAS_KKTP' }}
            </span>
            <button
              type="button"
              @click="downloadTpMatrixExcel"
              class="px-3.5 py-1.5 rounded-xl text-xs font-bold bg-emerald-600 hover:bg-emerald-500 text-white shadow-sm transition-colors cursor-pointer"
            >
              📥 Download Nilai TP (.xlsx)
            </button>
          </div>
        </div>

        <div v-if="!tpMatrix || !tpMatrix.students?.length" class="p-10 text-center text-sm text-slate-500">
          Belum ada data siswa atau TP pada kelas ini.
        </div>

        <div v-else class="overflow-x-auto">
          <table class="w-full text-left border-collapse text-xs">
            <thead>
              <tr class="bg-slate-100 border-b border-slate-200">
                <th class="px-4 py-3 font-bold text-slate-600 uppercase w-10">No</th>
                <th class="px-4 py-3 font-bold text-slate-600 uppercase min-w-[180px]">Siswa</th>
                <th v-for="tp in tpMatrix.tps" :key="tp.id_tp" class="px-4 py-3 font-bold text-slate-600 uppercase text-center min-w-[140px]">
                  <div class="font-mono text-indigo-500">{{ tp.kode_tp }}</div>
                  <div class="text-[10px] font-normal text-slate-500">Target {{ tp.target_sumatif }} Sumatif • KKTP {{ tp.batas_kktp }}</div>
                </th>
                <th class="px-4 py-3 font-bold text-slate-600 uppercase text-center min-w-[140px] bg-indigo-500/5">
                  Rata-Rata Mapel
                </th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-200">
              <tr v-for="(st, idx) in tpMatrix.students" :key="st.id_siswa" class="hover:bg-slate-100">
                <td class="px-4 py-3 text-slate-500">{{ idx + 1 }}</td>
                <td class="px-4 py-3">
                  <div class="font-bold text-slate-900">{{ st.nama_siswa }}</div>
                  <div class="text-[10px] text-slate-500 font-mono">{{ st.nis }} • Kumpul Wajib: {{ st.mandatory_submitted }}/{{ st.mandatory_total }}</div>
                </td>
                <td v-for="tpRow in st.tps" :key="tpRow.id_tp" class="px-4 py-3 text-center">
                  <div v-if="tpRow.nilai === null" class="text-[11px] text-slate-500 italic">
                    {{ tpRow.label_kelengkapan }}
                  </div>
                  <div v-else class="space-y-0.5">
                    <div class="text-sm font-black" :class="tpRow.kompetensi_status === 'TERCAPAI' ? 'text-emerald-500' : 'text-amber-500'">
                      {{ tpRow.nilai }}
                    </div>
                    <div class="flex items-center justify-center gap-1 flex-wrap">
                      <span class="px-1.5 py-0.2 rounded text-[9px] font-bold" :class="tpRow.is_final ? 'bg-emerald-500/15 text-emerald-500' : 'bg-amber-500/15 text-amber-500'">
                        {{ tpRow.label_kelengkapan }} ({{ tpRow.graded_sumatif_count }}/{{ tpRow.target_sumatif_count }})
                      </span>
                    </div>
                  </div>
                </td>
                <td class="px-4 py-3 text-center bg-indigo-500/5">
                  <div v-if="st.rata_tp === null" class="text-[11px] text-slate-500 italic">Belum dinilai</div>
                  <div v-else>
                    <div class="text-base font-black text-indigo-500">{{ st.rata_tp }}</div>
                    <span class="px-2 py-0.5 rounded text-[9px] font-bold" :class="st.is_mapel_final ? 'bg-emerald-500/15 text-emerald-500' : 'bg-amber-500/15 text-amber-500'">
                      {{ st.label_status_mapel }}
                    </span>
                  </div>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <!-- =========================================================================
         MODAL 1: TAMBAH / EDIT CP
         ========================================================================= -->
    <div v-if="cpModal.open" class="fixed inset-0 bg-black/60 backdrop-blur-sm z-50 flex items-center justify-center p-4">
      <form @submit.prevent="submitCp" class="w-full max-w-lg rounded-2xl border border-slate-200 overflow-hidden shadow-2xl" style="background: var(--card)">
        <div class="px-5 py-4 border-b border-slate-200 flex items-center justify-between">
          <h3 class="font-bold text-slate-900 text-sm">{{ cpModal.id_cp ? 'Edit Elemen Pembelajaran' : 'Tambah Elemen (di bawah CP)' }}</h3>
          <button type="button" @click="cpModal.open = false" class="text-slate-500 hover:text-slate-900 font-bold cursor-pointer">✕</button>
        </div>
        <div class="p-5 space-y-3.5 max-h-[75vh] overflow-y-auto">
          <div class="grid grid-cols-2 gap-3">
            <div>
              <label class="block text-xs font-bold text-slate-600 mb-1">Kode Elemen *</label>
              <input v-model="cpForm.kode_cp" required placeholder="EL-1" class="w-full bg-slate-100 border border-slate-200 rounded-xl px-3 py-2 text-sm text-slate-900" />
            </div>
            <div>
              <label class="block text-xs font-bold text-slate-600 mb-1">Fase (Opsional)</label>
              <input v-model="cpForm.fase" placeholder="E / F" class="w-full bg-slate-100 border border-slate-200 rounded-xl px-3 py-2 text-sm text-slate-900" />
            </div>
          </div>
          <div>
            <label class="block text-xs font-bold text-slate-600 mb-1">Nama Elemen *</label>
            <input v-model="cpForm.elemen" required placeholder="Contoh: Jaringan Komputer / Proses Bisnis" class="w-full bg-slate-100 border border-slate-200 rounded-xl px-3 py-2 text-sm text-slate-900" />
          </div>
          <div>
            <label class="block text-xs font-bold text-slate-600 mb-1">Uraian Capaian Elemen *</label>
            <textarea v-model="cpForm.deskripsi_cp" required rows="4" placeholder="Salin uraian capaian elemen sesuai SK BSKAP..." class="w-full bg-slate-100 border border-slate-200 rounded-xl px-3 py-2 text-sm text-slate-900"></textarea>
          </div>
          <div>
            <label class="block text-xs font-bold text-slate-600 mb-1">Sumber / Versi Acuan (Opsional)</label>
            <input v-model="cpForm.sumber_acuan" placeholder="Contoh: SK BSKAP No. 032/H/KR/2024" class="w-full bg-slate-100 border border-slate-200 rounded-xl px-3 py-2 text-sm text-slate-900" />
          </div>
        </div>
        <div class="px-5 py-3.5 border-t border-slate-200 flex justify-end gap-2 bg-slate-100">
          <button type="button" @click="cpModal.open = false" class="px-4 py-2 rounded-xl text-xs font-bold border border-slate-200 text-slate-600 cursor-pointer">Batal</button>
          <button type="submit" :disabled="cpForm.processing" class="px-4 py-2 rounded-xl text-xs font-bold bg-indigo-600 text-white cursor-pointer">Simpan Elemen</button>
        </div>
      </form>
    </div>

    <!-- =========================================================================
         MODAL 2: TAMBAH MATERI CP
         ========================================================================= -->
    <div v-if="matModal.open" class="fixed inset-0 bg-black/60 backdrop-blur-sm z-50 flex items-center justify-center p-4">
      <form @submit.prevent="submitMaterial" class="w-full max-w-lg rounded-2xl border border-slate-200 overflow-hidden shadow-2xl" style="background: var(--card)">
        <div class="px-5 py-4 border-b border-slate-200 flex items-center justify-between">
          <h3 class="font-bold text-slate-900 text-sm">📖 Tambah Materi pada {{ matModal.cp?.kode_cp }}</h3>
          <button type="button" @click="matModal.open = false" class="text-slate-500 hover:text-slate-900 font-bold cursor-pointer">✕</button>
        </div>
        <div class="p-5 space-y-3.5">
          <div v-if="matModal.cp?.tps?.length">
            <label class="block text-xs font-bold text-slate-600 mb-1">Kaitkan ke Topik (TP) Tertentu (Opsional)</label>
            <select v-model="matForm.id_tp" class="w-full bg-slate-100 border border-slate-200 rounded-xl px-3 py-2 text-xs text-slate-900">
              <option value="">— Umum (Untuk seluruh Elemen {{ matModal.cp?.kode_cp }}) —</option>
              <option v-for="t in matModal.cp.tps" :key="t.id_tp" :value="t.id_tp">
                {{ t.kode_tp }} — {{ t.deskripsi_tp }}
              </option>
            </select>
          </div>
          <div>
            <label class="block text-xs font-bold text-slate-600 mb-1">Judul Materi *</label>
            <input v-model="matForm.judul_materi" required placeholder="Contoh: Modul 1 — Konsep Pengalamatan IPv4 & Subnetting" class="w-full bg-slate-100 border border-slate-200 rounded-xl px-3 py-2 text-sm text-slate-900" />
          </div>
          <div>
            <label class="block text-xs font-bold text-slate-600 mb-1">Ringkasan / Isi Materi (Opsional)</label>
            <textarea v-model="matForm.ringkasan" rows="3" placeholder="Catatan ringkas materi yang dapat langsung dibaca siswa..." class="w-full bg-slate-100 border border-slate-200 rounded-xl px-3 py-2 text-sm text-slate-900"></textarea>
          </div>
          <div>
            <label class="block text-xs font-bold text-slate-600 mb-1">Tautan Video / Slide / Artikel (Opsional)</label>
            <input v-model="matForm.tautan_url" type="url" placeholder="https://..." class="w-full bg-slate-100 border border-slate-200 rounded-xl px-3 py-2 text-sm text-slate-900" />
          </div>
          <div>
            <label class="block text-xs font-bold text-slate-600 mb-1">Lampiran Berkas PDF / PPT / DOC (Opsional, Maks 30MB)</label>
            <input type="file" @change="e => matForm.file = e.target.files[0] || null" class="w-full bg-slate-100 border border-slate-200 rounded-xl px-3 py-2 text-xs text-slate-900" />
          </div>
        </div>
        <div class="px-5 py-3.5 border-t border-slate-200 flex justify-end gap-2 bg-slate-100">
          <button type="button" @click="matModal.open = false" class="px-4 py-2 rounded-xl text-xs font-bold border border-slate-200 text-slate-600 cursor-pointer">Batal</button>
          <button type="submit" :disabled="matForm.processing" class="px-4 py-2 rounded-xl text-xs font-bold bg-indigo-600 text-white cursor-pointer">Simpan Materi</button>
        </div>
      </form>
    </div>

    <!-- =========================================================================
         MODAL 3: TAMBAH / EDIT TP (+ KKTP & JUMLAH SLOT PENILAIAN)
         ========================================================================= -->
    <div v-if="tpModal.open" class="fixed inset-0 bg-black/60 backdrop-blur-sm z-50 flex items-center justify-center p-4">
      <form @submit.prevent="submitTp" class="w-full max-w-xl rounded-2xl border border-slate-200 overflow-hidden shadow-2xl" style="background: var(--card)">
        <div class="px-5 py-4 border-b border-slate-200 flex items-center justify-between">
          <h3 class="font-bold text-slate-900 text-sm">{{ tpModal.id_tp ? 'Edit Tujuan Pembelajaran (TP)' : `Tambah TP di bawah ${tpModal.cp?.kode_cp}` }}</h3>
          <button type="button" @click="tpModal.open = false" class="text-slate-500 hover:text-slate-900 font-bold cursor-pointer">✕</button>
        </div>
        <div class="p-5 space-y-3.5 max-h-[75vh] overflow-y-auto">
          <div>
            <label class="block text-xs font-bold text-slate-600 mb-1">Topik / Tujuan Pembelajaran (TP) *</label>
            <textarea v-model="tpForm.deskripsi_tp" required rows="2" placeholder="Contoh: Peserta didik mampu merancang subnetting dan mengonfigurasi IPv4 pada router." class="w-full bg-slate-100 border border-slate-200 rounded-xl px-3 py-2 text-sm text-slate-900"></textarea>
          </div>

          <details class="rounded-xl border border-slate-200 bg-slate-100/70 p-3">
            <summary class="text-xs font-bold text-slate-700 cursor-pointer select-none">⚙️ Opsi Lanjutan (Kode TP, KKTP, Jumlah Rencana Tugas)</summary>
            <div class="mt-3 space-y-3">
              <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <div>
                  <label class="block text-xs font-bold text-slate-600 mb-1">Kode TP</label>
                  <input v-model="tpForm.kode_tp" placeholder="Otomatis" class="w-full bg-[#ffffff] border border-slate-200 rounded-xl px-3 py-2 text-sm text-slate-900" />
                </div>
                <div>
                  <label class="block text-xs font-bold text-slate-600 mb-1">Rencana Tugas Awal</label>
                  <input v-model.number="tpForm.target_penilaian_sumatif" type="number" min="1" max="15" class="w-full bg-[#ffffff] border border-slate-200 rounded-xl px-3 py-2 text-sm text-slate-900 font-bold" />
                </div>
                <div>
                  <label class="block text-xs font-bold text-slate-600 mb-1">Angka KKTP (Opsional)</label>
                  <input v-model.number="tpForm.batas_kktp" type="number" min="0" max="100" placeholder="Default KKM" class="w-full bg-[#ffffff] border border-slate-200 rounded-xl px-3 py-2 text-sm text-slate-900" />
                </div>
              </div>
              <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">Indikator / Kriteria Ketercapaian (KKTP)</label>
                <textarea v-model="tpForm.kriteria_ketercapaian" rows="2" placeholder="Opsional..." class="w-full bg-[#ffffff] border border-slate-200 rounded-xl px-3 py-2 text-sm text-slate-900"></textarea>
              </div>
            </div>
          </details>

          <div v-if="tpModal.cp?.materials?.length">
            <label class="block text-xs font-bold text-slate-600 mb-1">Materi CP yang Direferensikan (Opsional)</label>
            <div class="space-y-1.5 bg-slate-100 p-3 rounded-xl border border-slate-200">
              <label v-for="m in tpModal.cp.materials" :key="m.id_cp_material" class="flex items-center gap-2 text-xs text-slate-800 cursor-pointer">
                <input type="checkbox" :value="m.id_cp_material" v-model="tpForm.material_ids" class="rounded" />
                <span>{{ m.judul_materi }}</span>
              </label>
            </div>
          </div>
        </div>
        <div class="px-5 py-3.5 border-t border-slate-200 flex justify-end gap-2 bg-slate-100">
          <button type="button" @click="tpModal.open = false" class="px-4 py-2 rounded-xl text-xs font-bold border border-slate-200 text-slate-600 cursor-pointer">Batal</button>
          <button type="submit" :disabled="tpForm.processing" class="px-4 py-2 rounded-xl text-xs font-bold bg-emerald-600 text-white cursor-pointer">
            Simpan Topik (TP)
          </button>
        </div>
      </form>
    </div>

    <!-- =========================================================================
         MODAL QUICK TASK: + BUAT TUGAS LANGSUNG DI BAWAH TP
         ========================================================================= -->
    <div v-if="quickTaskModal.open" class="fixed inset-0 bg-black/60 backdrop-blur-sm z-50 flex items-center justify-center p-4">
      <form @submit.prevent="submitQuickTask" class="w-full max-w-lg rounded-2xl border border-slate-200 overflow-hidden shadow-2xl" style="background: var(--card)">
        <div class="px-5 py-4 border-b border-slate-200 flex items-center justify-between">
          <div>
            <h3 class="font-bold text-slate-900 text-sm">📝 Buat Tugas Baru</h3>
            <p class="text-[11px] text-slate-500">{{ quickTaskModal.tp?.kode_tp }} — {{ quickTaskModal.tp?.deskripsi_tp }}</p>
          </div>
          <button type="button" @click="quickTaskModal.open = false" class="text-slate-500 hover:text-slate-900 font-bold cursor-pointer">✕</button>
        </div>
        <div class="p-5 space-y-3.5 max-h-[75vh] overflow-y-auto">
          <div>
            <label class="block text-xs font-bold text-slate-600 mb-1">Judul Tugas / Penilaian *</label>
            <input v-model="quickTaskForm.judul" required placeholder="Contoh: Latihan Subnetting Kelas C" class="w-full bg-slate-100 border border-slate-200 rounded-xl px-3 py-2 text-sm text-slate-900" />
          </div>
          <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div>
              <label class="block text-xs font-bold text-slate-600 mb-1">Kategori Nilai</label>
              <select v-model="quickTaskForm.fungsi_asesmen" class="w-full bg-slate-100 border border-slate-200 rounded-xl px-3 py-2 text-xs text-slate-900 font-semibold">
                <option value="SUMATIF">Nilai Harian (Masuk Rapor)</option>
                <option value="FORMATIF">Latihan (Tidak Masuk Rapor)</option>
              </select>
            </div>
            <div>
              <label class="block text-xs font-bold text-slate-600 mb-1">Kapan Tampil di Siswa?</label>
              <select v-model="quickTaskForm.status" class="w-full bg-slate-100 border border-slate-200 rounded-xl px-3 py-2 text-xs text-slate-900 font-semibold">
                <option value="AKTIF">🚀 Langsung Aktif Sekarang</option>
                <option value="DRAFT">📝 Simpan Draft (Untuk Sesi KBM)</option>
              </select>
            </div>
          </div>
          <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div>
              <label class="block text-xs font-bold text-slate-600 mb-1">Jenis</label>
              <select v-model="quickTaskForm.jenis_kegiatan" class="w-full bg-slate-100 border border-slate-200 rounded-xl px-3 py-2 text-xs text-slate-900">
                <option value="TUGAS">Tugas</option>
                <option value="PROJECT">Proyek</option>
                <option value="ULANGAN_HARIAN">Ulangan Harian</option>
                <option value="PRAKTIK">Praktik</option>
              </select>
            </div>
            <div>
              <label class="block text-xs font-bold text-slate-600 mb-1">Tenggat Waktu</label>
              <select v-model="quickTaskForm.deadline_mode" class="w-full bg-slate-100 border border-slate-200 rounded-xl px-3 py-2 text-xs text-slate-900">
                <option value="HARI_INI">⚡ Selesai Hari Ini</option>
                <option value="TANGGAL">📅 Tanggal Tertentu</option>
                <option value="TANPA_BATAS">🔓 Tanpa Batas Waktu</option>
              </select>
            </div>
          </div>
          <div v-if="quickTaskForm.deadline_mode === 'TANGGAL'">
            <label class="block text-xs font-bold text-slate-600 mb-1">Batas Tanggal &amp; Jam</label>
            <input v-model="quickTaskForm.deadline" type="datetime-local" required class="w-full bg-slate-100 border border-slate-200 rounded-xl px-3 py-2 text-xs text-slate-900" />
          </div>
          <div>
            <label class="block text-xs font-bold text-slate-600 mb-1">Instruksi (Opsional)</label>
            <textarea v-model="quickTaskForm.instruksi" rows="2" placeholder="Catatan pengerjaan untuk siswa..." class="w-full bg-slate-100 border border-slate-200 rounded-xl px-3 py-2 text-xs text-slate-900"></textarea>
          </div>
          <div>
            <div class="flex items-center justify-between gap-2 mb-1">
              <label class="block text-xs font-bold text-slate-600">Pilih Kelas Sasaran *</label>
              <span v-if="sameGradeClassIds.length > 1" class="text-[11px] font-semibold text-emerald-700">
                Otomatis dipilih {{ sameGradeClassIds.length }} kelas se-grade
              </span>
            </div>
            <div class="flex flex-wrap gap-2 bg-slate-100 p-3 rounded-xl border border-slate-200">
              <label v-for="c in activeSubjectClasses" :key="'qt-'+c.id_kelas" class="flex items-center gap-1.5 text-xs text-slate-800 cursor-pointer px-2 py-1 rounded-lg bg-[#ffffff] border border-slate-200">
                <input type="checkbox" :value="c.id_kelas" v-model="quickTaskForm.class_ids" class="rounded" />
                <span>{{ c.nama_kelas }}</span>
              </label>
            </div>
          </div>
        </div>
        <div class="px-5 py-3.5 border-t border-slate-200 flex justify-end gap-2 bg-slate-100">
          <button type="button" @click="quickTaskModal.open = false" class="px-4 py-2 rounded-xl text-xs font-bold border border-slate-200 text-slate-600 cursor-pointer">Batal</button>
          <button type="submit" :disabled="quickTaskForm.processing || !quickTaskForm.class_ids.length" class="px-4 py-2 rounded-xl text-xs font-bold bg-emerald-600 text-white cursor-pointer disabled:opacity-50">
            Simpan Tugas
          </button>
        </div>
      </form>
    </div>

    <!-- =========================================================================
         MODAL 4: KELOLA URUTAN KEGIATAN (TUGAS 1 -> TUGAS 2 -> UH) & PUBLIKASI KELAS
         ========================================================================= -->
    <div v-if="slotsModal.open" class="fixed inset-0 bg-black/70 backdrop-blur-sm z-50 flex items-center justify-center p-3 sm:p-5">
      <form @submit.prevent="submitSlots" class="w-full max-w-4xl rounded-2xl border border-slate-200 overflow-hidden shadow-2xl flex flex-col max-h-[90vh]" style="background: var(--card)">
        <div class="px-5 py-4 border-b border-slate-200 flex items-center justify-between">
          <div>
            <h3 class="font-bold text-slate-900 text-sm">⚙️ Susun Urutan Kegiatan &amp; Publikasi — {{ slotsModal.tp?.kode_tp }}</h3>
            <p class="text-[11px] text-slate-500">Siswa wajib mengumpulkan urutan sebelumnya untuk membuka urutan berikutnya. Pilih secara sadar fungsi Formatif (0% rapor) vs Sumatif TP.</p>
          </div>
          <button type="button" @click="slotsModal.open = false" class="text-slate-500 hover:text-slate-900 font-bold cursor-pointer">✕</button>
        </div>

        <div class="p-5 space-y-4 overflow-y-auto flex-1">
          <!-- Pilihan Kelas Sasaran Publikasi -->
          <div class="p-3.5 rounded-xl bg-indigo-500/5 border border-indigo-500/20 space-y-2">
            <div class="text-xs font-bold text-slate-900">Terapkan Pengaturan Publikasi &amp; Deadline Ini ke Kelas:</div>
            <div class="flex flex-wrap gap-3">
              <label v-for="cls in activeSubjectClasses" :key="cls.id_kelas" class="flex items-center gap-1.5 text-xs font-semibold text-slate-800 cursor-pointer">
                <input type="checkbox" :value="cls.id_kelas" v-model="slotsForm.target_class_ids" class="rounded" />
                <span>{{ cls.nama_kelas }}</span>
              </label>
            </div>
          </div>

          <!-- Daftar Slot Berurutan -->
          <div v-for="(s, idx) in slotsForm.slots" :key="idx" class="p-4 rounded-xl border border-slate-200 bg-slate-100 space-y-3">
            <div class="flex items-center justify-between gap-2">
              <span class="px-2.5 py-0.5 rounded-lg text-xs font-black bg-indigo-600 text-white">URUTAN #{{ idx + 1 }}</span>
              <button
                v-if="slotsForm.slots.length > 1"
                type="button"
                @click="removeSlotRow(idx)"
                class="text-xs text-rose-400 hover:underline font-bold cursor-pointer"
              >
                Hapus Slot #{{ idx + 1 }}
              </button>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-4 gap-3">
              <div class="sm:col-span-2">
                <label class="block text-[11px] font-bold text-slate-600 mb-1">Judul Kegiatan *</label>
                <input v-model="s.judul" required class="w-full bg-[#ffffff] border border-slate-200 rounded-lg px-3 py-2 text-xs text-slate-900 font-bold" />
              </div>

              <div>
                <label class="block text-[11px] font-bold text-slate-600 mb-1">Fungsi Asesmen *</label>
                <select v-model="s.fungsi_asesmen" class="w-full bg-[#ffffff] border border-slate-200 rounded-lg px-2.5 py-2 text-xs text-slate-900 font-semibold">
                  <option value="SUMATIF">Penilaian Sumatif TP (Masuk Rapor)</option>
                  <option value="FORMATIF">Latihan Formatif (0% Rapor)</option>
                </select>
              </div>

              <div>
                <label class="block text-[11px] font-bold text-slate-600 mb-1">Jenis Kegiatan *</label>
                <select v-model="s.jenis_kegiatan" class="w-full bg-[#ffffff] border border-slate-200 rounded-lg px-2.5 py-2 text-xs text-slate-900">
                  <option value="TUGAS">Tugas</option>
                  <option value="PROJECT">Proyek / Produk</option>
                  <option value="ULANGAN_HARIAN">Ulangan Harian (SLM)</option>
                  <option value="PRAKTIK">Praktik / Observasi</option>
                </select>
              </div>
            </div>

            <div>
              <label class="block text-[11px] font-bold text-slate-600 mb-1">Instruksi Pengerjaan &amp; Rubrik Ringkas</label>
              <textarea v-model="s.instruksi" rows="2" placeholder="Tuliskan langkah pengerjaan, format bukti yang diminta, dan kriteria penilaian..." class="w-full bg-[#ffffff] border border-slate-200 rounded-lg px-3 py-2 text-xs text-slate-900"></textarea>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-4 gap-3 items-end">
              <div>
                <label class="block text-[11px] font-bold text-slate-600 mb-1">Bentuk Bukti *</label>
                <select v-model="s.bentuk_bukti" class="w-full bg-[#ffffff] border border-slate-200 rounded-lg px-2.5 py-2 text-xs text-slate-900">
                  <option value="UPLOAD_FILE">Upload Berkas Siswa</option>
                  <option value="TEKS_TAUTAN">Jawaban Teks / Tautan</option>
                  <option value="INPUT_GURU">Tes Tulis / Praktik (Dinilai Guru)</option>
                  <option value="UJIAN_LIVE">Ujian Live / Bank Soal</option>
                </select>
              </div>

              <div>
                <label class="block text-[11px] font-bold text-slate-600 mb-1">Status Publikasi Kelas *</label>
                <select v-model="s.class_status" class="w-full bg-[#ffffff] border border-slate-200 rounded-lg px-2.5 py-2 text-xs text-slate-900 font-bold">
                  <option value="DRAFT">DRAFT (Belum Tampil)</option>
                  <option value="AKTIF">AKTIF (Dipublikasikan)</option>
                  <option value="DITUTUP">DITUTUP (Tutup Kumpul)</option>
                  <option value="SELESAI">SELESAI</option>
                </select>
              </div>

              <div>
                <label class="block text-[11px] font-bold text-slate-600 mb-1">Tenggat Waktu *</label>
                <select v-model="s.deadline_mode" class="w-full bg-[#ffffff] border border-slate-200 rounded-lg px-2.5 py-2 text-xs text-slate-900 font-semibold">
                  <option value="HARI_INI">⚡ Selesai Hari Ini (23:59)</option>
                  <option value="TANGGAL">📅 Tanggal Tertentu (Proyek/PR)</option>
                  <option value="TANPA_BATAS">🔓 Tanpa Batas Waktu (Fleksibel)</option>
                </select>
                <input v-if="s.deadline_mode === 'TANGGAL'" v-model="s.deadline" type="datetime-local" class="mt-1.5 w-full bg-[#ffffff] border border-slate-200 rounded-lg px-2.5 py-1.5 text-xs text-slate-900" />
              </div>

              <div class="space-y-1">
                <label class="flex items-center gap-1.5 text-xs font-semibold text-slate-800 cursor-pointer">
                  <input type="checkbox" v-model="s.wajib_urut" class="rounded" />
                  Wajib jadi syarat buka berikutnya
                </label>
                <label v-if="s.deadline_mode !== 'TANPA_BATAS'" class="flex items-center gap-1.5 text-[11px] text-slate-600 cursor-pointer">
                  <input type="checkbox" v-model="s.allow_late_submit" class="rounded" />
                  Tetap bisa kumpul lewat tenggat (ditandai Terlambat)
                </label>
                <label class="flex items-center gap-1.5 text-[11px] text-slate-500 cursor-pointer">
                  <input type="checkbox" v-model="s.confirm_function_change" class="rounded" />
                  Konfirmasi bila ubah fungsi
                </label>
              </div>
            </div>
          </div>

          <button
            type="button"
            @click="addSlotRow"
            class="w-full py-2.5 rounded-xl border border-dashed border-indigo-500/40 text-xs font-bold text-indigo-500 hover:bg-indigo-500/5 cursor-pointer"
          >
            + Tambah Urutan Kegiatan Berikutnya (Tugas / Proyek / Ulangan Harian)
          </button>
        </div>

        <div class="px-5 py-3.5 border-t border-slate-200 flex justify-end gap-2 bg-slate-100">
          <button type="button" @click="slotsModal.open = false" class="px-4 py-2 rounded-xl text-xs font-bold border border-slate-200 text-slate-600 cursor-pointer">Batal</button>
          <button type="submit" :disabled="slotsForm.processing" class="px-5 py-2 rounded-xl text-xs font-bold bg-indigo-600 hover:bg-indigo-500 text-white cursor-pointer">
            💾 Simpan Urutan &amp; Publikasikan
          </button>
        </div>
      </form>
    </div>

    <!-- =========================================================================
         MODAL 5: ULANGAN HARIAN LINTAS TP (GABUNGAN BEBERAPA TP)
         ========================================================================= -->
    <div v-if="crossModal.open" class="fixed inset-0 bg-black/60 backdrop-blur-sm z-50 flex items-center justify-center p-4">
      <form @submit.prevent="submitCrossTp" class="w-full max-w-lg rounded-2xl border border-slate-200 overflow-hidden shadow-2xl" style="background: var(--card)">
        <div class="px-5 py-4 border-b border-slate-200 flex items-center justify-between">
          <h3 class="font-bold text-slate-900 text-sm">🎯 Ulangan Harian Gabungan Beberapa TP ({{ activeClassName }})</h3>
          <button type="button" @click="crossModal.open = false" class="text-slate-500 hover:text-slate-900 font-bold cursor-pointer">✕</button>
        </div>
        <div class="p-5 space-y-3.5 max-h-[75vh] overflow-y-auto">
          <div>
            <label class="block text-xs font-bold text-slate-600 mb-1">Judul Ulangan Harian / Sumatif Lingkup Materi *</label>
            <input v-model="crossForm.judul" required placeholder="Contoh: Ulangan Harian 1 (TP-1.1 & TP-1.2)" class="w-full bg-slate-100 border border-slate-200 rounded-xl px-3 py-2 text-sm text-slate-900" />
          </div>
          <div>
            <label class="block text-xs font-bold text-slate-600 mb-1">Pilih Minimal 2 TP yang Diujikan *</label>
            <div class="space-y-1.5 bg-slate-100 p-3 rounded-xl border border-slate-200 max-h-44 overflow-y-auto">
              <label v-for="tp in allTpsFlat" :key="tp.id_tp" class="flex items-start gap-2 text-xs text-slate-800 cursor-pointer">
                <input type="checkbox" :value="tp.id_tp" v-model="crossForm.tp_ids" class="mt-0.5 rounded" />
                <span><strong>{{ tp.kode_tp }}</strong> — {{ tp.deskripsi_tp }}</span>
              </label>
            </div>
          </div>
          <div class="grid grid-cols-2 gap-3">
            <div>
              <label class="block text-xs font-bold text-slate-600 mb-1">Bentuk Pelaksanaan *</label>
              <select v-model="crossForm.bentuk_bukti" class="w-full bg-slate-100 border border-slate-200 rounded-xl px-3 py-2 text-xs text-slate-900">
                <option value="INPUT_GURU">Tes Tulis / Praktik (Input Nilai Guru)</option>
                <option value="UPLOAD_FILE">Upload Lembar Jawaban Siswa</option>
                <option value="TEKS_TAUTAN">Jawaban Teks / Tautan</option>
              </select>
            </div>
            <div>
              <label class="block text-xs font-bold text-slate-600 mb-1">Status Publikasi *</label>
              <select v-model="crossForm.status" class="w-full bg-slate-100 border border-slate-200 rounded-xl px-3 py-2 text-xs text-slate-900 font-bold">
                <option value="AKTIF">AKTIF</option>
                <option value="DRAFT">DRAFT</option>
                <option value="SELESAI">SELESAI</option>
              </select>
            </div>
          </div>
          <div>
            <label class="block text-xs font-bold text-slate-600 mb-1">Catatan / Kisi-kisi (Opsional)</label>
            <textarea v-model="crossForm.deskripsi" rows="2" class="w-full bg-slate-100 border border-slate-200 rounded-xl px-3 py-2 text-xs text-slate-900"></textarea>
          </div>
          <div v-if="!crossForm.id_tugas && activeSubjectClasses.length > 1">
            <div class="flex items-center justify-between gap-2 mb-1">
              <label class="block text-xs font-bold text-slate-600">Salin Otomatis ke Kelas Sasaran (Grade Sama)</label>
              <span v-if="sameGradeClassIds.length > 1" class="text-[11px] font-semibold text-emerald-700">
                {{ sameGradeClassIds.length }} kelas se-grade dipilih
              </span>
            </div>
            <div class="flex flex-wrap gap-2 bg-slate-100 p-3 rounded-xl border border-slate-200">
              <label v-for="c in activeSubjectClasses" :key="'cr-'+c.id_kelas" class="flex items-center gap-1.5 text-xs text-slate-800 cursor-pointer px-2 py-1 rounded-lg bg-[#ffffff] border border-slate-200">
                <input type="checkbox" :value="c.id_kelas" v-model="crossForm.target_class_ids" class="rounded" />
                <span>{{ c.nama_kelas }}</span>
              </label>
            </div>
          </div>
        </div>
        <div class="px-5 py-3.5 border-t border-slate-200 flex justify-end gap-2 bg-slate-100">
          <button type="button" @click="crossModal.open = false" class="px-4 py-2 rounded-xl text-xs font-bold border border-slate-200 text-slate-600 cursor-pointer">Batal</button>
          <button type="submit" :disabled="crossForm.processing || crossForm.tp_ids.length < 2" class="px-4 py-2 rounded-xl text-xs font-bold bg-amber-600 text-white disabled:opacity-50 cursor-pointer">
            Simpan UH Lintas TP
          </button>
        </div>
      </form>
    </div>

    <!-- =========================================================================
         MODAL 6: PANEL PENILAIAN TERPADU, REMEDIAL & DISPENSASI BUKA KUNCI
         ========================================================================= -->
    <div v-if="gradingDrawer.open" class="fixed inset-0 bg-black/70 backdrop-blur-sm z-50 flex items-center justify-center p-3 sm:p-5">
      <div class="w-full max-w-5xl rounded-2xl border border-slate-200 overflow-hidden shadow-2xl flex flex-col max-h-[92vh]" style="background: var(--card)">
        <div class="px-5 py-4 border-b border-slate-200 flex items-center justify-between gap-3">
          <div v-if="gradingDrawer.assignment">
            <div class="flex items-center gap-2 flex-wrap">
              <span class="px-2 py-0.5 rounded text-[10px] font-extrabold bg-indigo-500/15 text-indigo-500">
                {{ gradingDrawer.assignment.fungsi_asesmen }}
              </span>
              <span class="text-xs text-slate-500">{{ labelBukti(gradingDrawer.assignment.bentuk_bukti) }}</span>
            </div>
            <h3 class="font-bold text-slate-900 text-base">{{ gradingDrawer.assignment.judul }} — Kelas {{ activeClassName }}</h3>
          </div>
          <button type="button" @click="closeGradingDrawer" class="text-slate-500 hover:text-slate-900 font-bold text-lg cursor-pointer">✕</button>
        </div>

        <div v-if="gradingDrawer.loading" class="p-12 text-center text-sm text-slate-500">
          Memuat data pengumpulan &amp; penilaian siswa...
        </div>

        <div v-else class="p-5 overflow-y-auto flex-1 space-y-3">
          <div
            v-for="st in gradingDrawer.students"
            :key="st.id_siswa"
            class="p-4 rounded-xl border border-slate-200 bg-slate-100 space-y-3"
          >
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
              <div>
                <div class="font-bold text-sm text-slate-900">{{ st.nama_siswa }} <span class="text-xs font-mono text-slate-500">({{ st.nis }})</span></div>
                <div class="flex flex-wrap items-center gap-2 mt-1 text-[11px]">
                  <span v-if="st.unlocked" class="px-2 py-0.5 rounded bg-emerald-500/15 text-emerald-500 font-bold">
                    {{ st.via_dispensation ? '🔓 Terbuka via Dispensasi Guru' : '🟢 Prasyarat Terpenuhi' }}
                  </span>
                  <span v-else class="px-2 py-0.5 rounded bg-amber-500/15 text-amber-500 font-bold">
                    🔒 {{ st.lock_reason }}
                  </span>

                  <span v-if="st.submission" class="px-2 py-0.5 rounded bg-indigo-500/15 text-indigo-500 font-bold">
                    {{ st.submission.status }} (Percobaan #{{ st.submission.attempt_number }})
                  </span>
                  <span v-else class="text-slate-500">Belum mengumpulkan</span>

                  <span v-if="st.submission?.is_remedial" class="px-2 py-0.5 rounded bg-purple-500/15 text-purple-400 font-bold">
                    🩹 Remedial (Awal: {{ st.submission.nilai_awal ?? '-' }} → Remedial: {{ st.submission.nilai_remedial ?? '-' }})
                  </span>
                </div>
              </div>

              <!-- Tombol Dispensasi Buka Kunci bila siswa terkunci urutan -->
              <button
                v-if="!st.unlocked"
                type="button"
                @click="promptDispensation(st)"
                class="px-3 py-1.5 rounded-lg text-xs font-bold bg-amber-500/15 text-amber-500 border border-amber-500/30 hover:bg-amber-500/25 shrink-0 cursor-pointer"
              >
                🔓 Beri Dispensasi Buka Kunci
              </button>
            </div>

            <!-- Bukti jawaban siswa bila ada -->
            <div v-if="st.submission" class="p-3 rounded-lg bg-[#ffffff] border border-slate-200 text-xs space-y-1.5">
              <div class="flex flex-wrap items-center gap-3">
                <a v-if="st.submission.has_file" :href="st.submission.file_path" target="_blank" class="font-bold text-indigo-500 hover:underline">
                  📎 Buka Berkas: {{ st.submission.file_name }}
                </a>
                <a v-if="st.submission.tautan_url" :href="st.submission.tautan_url" target="_blank" class="font-bold text-sky-500 hover:underline">
                  🔗 {{ st.submission.tautan_url }}
                </a>
                <span class="text-slate-500">Dikumpul: {{ st.submission.submitted_at }}</span>
              </div>
              <div v-if="st.submission.jawaban_teks" class="text-slate-800 whitespace-pre-line border-t border-slate-200 pt-1.5">
                {{ st.submission.jawaban_teks }}
              </div>
              <div v-if="st.submission.catatan" class="text-slate-500 italic">Catatan siswa: {{ st.submission.catatan }}</div>
            </div>

            <!-- Form Input Nilai / Per-TP / Perbaikan / Remedial -->
            <div class="grid grid-cols-1 md:grid-cols-12 gap-2.5 items-end pt-1">
              <template v-if="gradingDrawer.assignment?.is_cross_tp">
                <div class="md:col-span-5 grid grid-cols-2 gap-2">
                  <div v-for="mtp in gradingDrawer.assignment.mapped_tps" :key="mtp.id_tp">
                    <label class="block text-[10px] font-bold text-slate-600">Skor {{ mtp.kode_tp }} (0-100)</label>
                    <input
                      v-model.number="st.draftTpScores[mtp.id_tp]"
                      type="number"
                      min="0"
                      max="100"
                      placeholder="0-100"
                      class="w-full bg-[#ffffff] border border-slate-200 rounded-lg px-2.5 py-1.5 text-xs text-slate-900 font-bold"
                    />
                  </div>
                </div>
              </template>
              <template v-else>
                <div class="md:col-span-2">
                  <label class="block text-[10px] font-bold text-slate-600">Nilai (0-100)</label>
                  <input
                    v-model.number="st.draftNilai"
                    type="number"
                    min="0"
                    max="100"
                    placeholder="0-100"
                    class="w-full bg-[#ffffff] border border-slate-200 rounded-lg px-2.5 py-1.5 text-xs text-slate-900 font-bold"
                  />
                </div>
              </template>

              <div :class="gradingDrawer.assignment?.is_cross_tp ? 'md:col-span-4' : 'md:col-span-6'">
                <label class="block text-[10px] font-bold text-slate-600">Feedback / Catatan Guru</label>
                <input
                  v-model="st.draftFeedback"
                  type="text"
                  placeholder="Umpan balik positif & catatan penguatan..."
                  class="w-full bg-[#ffffff] border border-slate-200 rounded-lg px-2.5 py-1.5 text-xs text-slate-900"
                />
              </div>

              <div :class="gradingDrawer.assignment?.is_cross_tp ? 'md:col-span-3' : 'md:col-span-4'" class="flex flex-wrap gap-1.5 justify-end">
                <button
                  type="button"
                  @click="saveStudentGrade(st, 'GRADE')"
                  class="px-3 py-1.5 rounded-lg text-xs font-bold bg-emerald-600 hover:bg-emerald-500 text-white cursor-pointer"
                >
                  💾 Simpan Nilai
                </button>
                <button
                  v-if="st.submission && !gradingDrawer.assignment?.is_cross_tp"
                  type="button"
                  @click="saveStudentGrade(st, 'REMEDIAL')"
                  class="px-2.5 py-1.5 rounded-lg text-xs font-bold bg-purple-600 hover:bg-purple-500 text-white cursor-pointer"
                  title="Simpan sebagai nilai hasil remedial (histori nilai awal tetap tersimpan)"
                >
                  🩹 Remedial
                </button>
                <button
                  v-if="st.submission"
                  type="button"
                  @click="saveStudentGrade(st, 'REJECT')"
                  class="px-2.5 py-1.5 rounded-lg text-xs font-bold bg-rose-500/15 text-rose-500 border border-rose-500/30 cursor-pointer"
                  title="Minta siswa mengumpulkan perbaikan (tanpa mengunci ulang tugas berikutnya)"
                >
                  🔄 Revisi
                </button>
              </div>
            </div>

            <!-- Histori perubahan nilai singkat -->
            <div v-if="st.submission?.histories?.length" class="text-[10px] text-slate-500 pt-1">
              Histori terakhir: {{ st.submission.histories[0].event_type }}
              <span v-if="st.submission.histories[0].nilai_baru !== null">
                ({{ st.submission.histories[0].nilai_lama ?? '-' }} → {{ st.submission.histories[0].nilai_baru }})
              </span>
              pada {{ st.submission.histories[0].waktu }}
            </div>
          </div>
        </div>
      </div>
    </div>
  </AppLayout>
</template>

<script setup>
import { Head, router, useForm } from '@inertiajs/vue3';
import { ref, reactive, computed } from 'vue';
import * as XLSX from 'xlsx';
import AppLayout from '@/Layouts/AppLayout.vue';

const props = defineProps({
  subjects: { type: Array, default: () => [] },
  selectedMapelId: Number,
  selectedKelasId: Number,
  isTeamTeaching: { type: Boolean, default: false },
  academicYear: String,
  semester: String,
  cps: { type: Array, default: () => [] },
  crossTpAssignments: { type: Array, default: () => [] },
  tpMatrix: Object,
  questionBanks: { type: Array, default: () => [] },
  defaultAllowedExt: { type: Array, default: () => ['pdf', 'doc', 'docx', 'jpg', 'jpeg', 'png', 'xlsx', 'zip'] },
  allowGlobalCpTpEdit: { type: Boolean, default: false },
  canAddCp: { type: Boolean, default: false },
  guruCpEditMode: { type: String, default: 'LOCKED' },
  globalCpTpDeadline: { type: String, default: null },
});

const activeView = ref('perangkat');

const ctx = reactive({
  id_mapel: props.selectedMapelId || '',
  id_kelas: props.selectedKelasId || '',
  academic_year: props.academicYear || '2026/2027',
  semester: props.semester || 'GANJIL',
});

const activeSubjectObj = computed(() => props.subjects.find(s => s.id_mapel == ctx.id_mapel) || null);
const cpFaseText = ref(activeSubjectObj.value?.cp_fase_umum || '');
const showCpFaseBox = ref(!cpFaseText.value);

const saveCpFase = () => {
  router.post('/guru/perangkat-pembelajaran/cp-fase', {
    id_mapel: ctx.id_mapel,
    cp_fase_umum: cpFaseText.value,
  }, { preserveScroll: true });
};

const downloadTemplateExcel = () => {
  const aoa = [
    ['Kode Elemen', 'Fase', 'Nama Elemen', 'Uraian Capaian Elemen', 'Kode TP', 'Deskripsi TP', 'KKTP', 'Jumlah Tugas'],
    [
      'EL-1',
      'E',
      'Proses Bisnis Bidang TJKT',
      'Peserta didik mampu memahami proses bisnis pada bidang teknik jaringan komputer dan telekomunikasi.',
      'TP-1.1',
      'Menjelaskan tahapan proses bisnis di bidang TJKT.',
      75,
      2,
    ],
    [
      '',
      '',
      '',
      '',
      'TP-1.2',
      'Menganalisis peluang usaha di bidang TJKT.',
      75,
      1,
    ],
    [
      'EL-2',
      'E',
      'Perkembangan Teknologi TJKT',
      'Peserta didik mampu memahami perkembangan teknologi pada perangkat teknik jaringan komputer dan telekomunikasi.',
      'TP-2.1',
      'Mengidentifikasi perkembangan teknologi jaringan 3G/4G/5G dan fiber optik.',
      75,
      2,
    ],
  ];
  const ws = XLSX.utils.aoa_to_sheet(aoa);
  ws['!merges'] = [
    { s: { r: 1, c: 0 }, e: { r: 2, c: 0 } },
    { s: { r: 1, c: 1 }, e: { r: 2, c: 1 } },
    { s: { r: 1, c: 2 }, e: { r: 2, c: 2 } },
    { s: { r: 1, c: 3 }, e: { r: 2, c: 3 } },
  ];
  ws['!cols'] = [
    { wch: 14 },
    { wch: 8 },
    { wch: 30 },
    { wch: 50 },
    { wch: 12 },
    { wch: 45 },
    { wch: 8 },
    { wch: 14 },
  ];
  ws['!rows'] = [{ hpt: 24 }, { hpt: 32 }, { hpt: 28 }, { hpt: 36 }];
  const wb = XLSX.utils.book_new();
  XLSX.utils.book_append_sheet(wb, ws, 'Format_Elemen_TP');
  XLSX.writeFile(wb, 'Format_Import_Elemen_TP.xlsx');
};

const handleImportCpTp = (event) => {
  const file = event.target.files?.[0];
  if (!file) return;
  const reader = new FileReader();
  reader.onload = (e) => {
    const wb = XLSX.read(e.target.result, { type: 'array' });
    const ws = wb.Sheets[wb.SheetNames[0]];

    // Isi otomatis sel hasil merge (cell gabungan) agar semua baris TP di bawahnya terbaca
    if (Array.isArray(ws['!merges'])) {
      for (const merge of ws['!merges']) {
        const masterAddr = XLSX.utils.encode_cell(merge.s);
        const masterCell = ws[masterAddr];
        if (!masterCell) continue;
        for (let R = merge.s.r; R <= merge.e.r; ++R) {
          for (let C = merge.s.c; C <= merge.e.c; ++C) {
            const addr = XLSX.utils.encode_cell({ r: R, c: C });
            if (!ws[addr]) ws[addr] = { ...masterCell };
          }
        }
      }
    }

    const rawRows = XLSX.utils.sheet_to_json(ws, { defval: '' });
    let lastKode = '';
    let lastFase = '';
    let lastElemen = '';
    let lastDesc = '';

    const rows = rawRows.map((r) => {
      const rawKode = String(r.kode_cp || r['Kode Elemen'] || r['Kode CP'] || '').trim();
      const rawFase = String(r.fase || r.Fase || '').trim();
      const rawElemen = String(r.elemen || r['Nama Elemen'] || r.Elemen || '').trim();
      const rawDesc = String(r.deskripsi_cp || r['Uraian Capaian Elemen'] || r['Deskripsi CP'] || '').trim();

      if (rawKode) lastKode = rawKode;
      if (rawFase) lastFase = rawFase;
      if (rawElemen) lastElemen = rawElemen;
      if (rawDesc) lastDesc = rawDesc;

      const kode_cp = rawKode || lastKode || 'EL-1';
      const elemen = rawElemen || lastElemen;
      const judul_cp = String(r.judul_cp || r['Judul CP'] || elemen || 'Elemen Pembelajaran').trim();
      const deskripsi_cp = rawDesc || lastDesc || judul_cp;

      return {
        elemen,
        fase: rawFase || lastFase,
        kode_cp,
        judul_cp,
        deskripsi_cp,
        kode_tp: String(r.kode_tp || r['Kode TP'] || '').trim(),
        deskripsi_tp: String(r.deskripsi_tp || r['Deskripsi TP'] || '').trim(),
        batas_kktp: r.batas_kktp || r.KKTP ? Number(r.batas_kktp || r.KKTP) : null,
        target_penilaian_sumatif: Number(r.target_penilaian_sumatif || r['Jumlah Tugas'] || 1),
      };
    }).filter((r) => r.kode_cp && (r.elemen || r.kode_tp));

    if (!rows.length) return;
    router.post('/guru/perangkat-pembelajaran/import-cp-tp', {
      id_mapel: ctx.id_mapel,
      academic_year: ctx.academic_year,
      semester: ctx.semester,
      rows,
    }, { preserveScroll: true });
  };
  reader.readAsArrayBuffer(file);
  event.target.value = '';
};

const activeSubjectClasses = computed(() => {
  const found = props.subjects.find(s => s.id_mapel == ctx.id_mapel);
  return found?.classes || [];
});

const activeClassName = computed(() => {
  const cls = activeSubjectClasses.value.find(c => c.id_kelas == ctx.id_kelas);
  return cls?.nama_kelas || '-';
});

const resolveGradePrefix = (cls) => {
  if (!cls) return '';
  const t = String(cls.tingkat || '').trim().toUpperCase();
  if (t) return t;
  const m = String(cls.nama_kelas || '').match(/^\s*(XII|XI|X|\d+)\b/i);
  return m ? m[1].toUpperCase() : '';
};

// Kelas se-tingkat (grade & mapel sama yang diampu guru) untuk auto-copy tugas/publikasi
const sameGradeClassIds = computed(() => {
  const current = activeSubjectClasses.value.find(c => Number(c.id_kelas) === Number(ctx.id_kelas));
  const grade = resolveGradePrefix(current);
  if (!grade) {
    return ctx.id_kelas ? [Number(ctx.id_kelas)] : [];
  }
  const matched = activeSubjectClasses.value
    .filter(c => resolveGradePrefix(c) === grade)
    .map(c => Number(c.id_kelas));
  return matched.length ? matched : (ctx.id_kelas ? [Number(ctx.id_kelas)] : []);
});

const downloadTpMatrixExcel = () => {
  const students = props.tpMatrix?.students || [];
  const tps = props.tpMatrix?.tps || [];
  if (!students.length) {
    window.dispatchEvent(new CustomEvent('toast', {
      detail: { message: 'Belum ada data nilai TP siswa untuk diunduh.', type: 'error' },
    }));
    return;
  }

  const mapelName = props.subjects.find(s => s.id_mapel == ctx.id_mapel)?.nama_mapel || 'Mapel';
  const kelasName = activeClassName.value || 'Kelas';
  const safeMapel = mapelName.replace(/[^\w\-]+/g, '_');
  const safeKelas = kelasName.replace(/[^\w\-]+/g, '_');

  const rows = students.map((st, idx) => {
    const row = {
      'No': idx + 1,
      'NIS': st.nis || '-',
      'Nama Siswa': st.nama_siswa || '-',
      'Kumpul Wajib': `${st.mandatory_submitted ?? 0}/${st.mandatory_total ?? 0}`,
    };
    (st.tps || []).forEach((tpRow, tIdx) => {
      const tpMeta = tps[tIdx];
      const colLabel = tpMeta ? `${tpMeta.kode_tp} (KKTP ${tpMeta.batas_kktp})` : `TP_${tIdx + 1}`;
      row[colLabel] = tpRow.nilai ?? '-';
    });
    row['Rata-Rata Mapel'] = st.rata_tp ?? '-';
    row['Status'] = st.label_status_mapel || '-';
    return row;
  });

  const tpListRows = tps.map((tp, idx) => ({
    'No': idx + 1,
    'Kode TP': tp.kode_tp || '-',
    'Deskripsi TP': tp.deskripsi_tp || '-',
    'Target Sumatif': tp.target_sumatif ?? '-',
    'KKTP': tp.batas_kktp ?? '-',
  }));

  const wb = XLSX.utils.book_new();
  const wsMatrix = XLSX.utils.json_to_sheet(rows);
  const wsTps = XLSX.utils.json_to_sheet(tpListRows.length ? tpListRows : [{ Info: 'Belum ada TP' }]);
  XLSX.utils.book_append_sheet(wb, wsMatrix, 'Rekap_Nilai_TP');
  XLSX.utils.book_append_sheet(wb, wsTps, 'Daftar_TP');
  XLSX.writeFile(wb, `Rekap_Nilai_TP_${safeMapel}_${safeKelas}_${ctx.semester}.xlsx`);

  window.dispatchEvent(new CustomEvent('toast', {
    detail: { message: `Rekap Nilai TP ${mapelName} (${kelasName}) berhasil diunduh.`, type: 'success' },
  }));
};

const visiblePreviewSlots = (slots = []) => slots.filter(slot =>
  slot.active_class_assignment && slot.active_class_assignment.status !== 'DRAFT'
);

const allTpsFlat = computed(() => {
  const out = [];
  props.cps.forEach(cp => {
    (cp.tps || []).forEach(tp => out.push(tp));
  });
  return out;
});

const onMapelChange = () => {
  const classes = activeSubjectClasses.value;
  ctx.id_kelas = classes[0]?.id_kelas || '';
  reloadContext();
};

const reloadContext = () => {
  router.get('/guru/perangkat-pembelajaran', {
    id_mapel: ctx.id_mapel,
    id_kelas: ctx.id_kelas,
    academic_year: ctx.academic_year,
    semester: ctx.semester,
  }, { preserveState: true, preserveScroll: true });
};

const viewBtnClass = (v) => [
  'px-3.5 py-2 rounded-xl text-xs font-bold transition-all cursor-pointer border',
  activeView.value === v
    ? 'bg-indigo-600 text-white border-indigo-600 shadow-sm'
    : 'bg-slate-100 text-slate-700 border-slate-200 hover:text-slate-900',
];

const labelJenis = (j) => ({
  TUGAS: 'Tugas',
  PROJECT: 'Proyek',
  ULANGAN_HARIAN: 'Ulangan Harian',
  PRAKTIK: 'Praktik',
}[j] || j);

const labelBukti = (b) => ({
  UPLOAD_FILE: 'Upload File',
  TEKS_TAUTAN: 'Teks / Tautan',
  INPUT_GURU: 'Input Nilai Guru',
  UJIAN_LIVE: 'Ujian Live',
}[b] || b);

const statusBadgeClass = (st) => ({
  AKTIF: 'bg-emerald-500/15 text-emerald-500 border border-emerald-500/30',
  SELESAI: 'bg-blue-500/15 text-blue-500 border border-blue-500/30',
  DITUTUP: 'bg-rose-500/15 text-rose-500 border border-rose-500/30',
  DRAFT: 'bg-amber-500/15 text-amber-500 border border-amber-500/30',
}[st] || 'bg-slate-100 text-slate-500 border border-slate-200');

// ---- CP Modal ----
const cpModal = reactive({ open: false, id_cp: null });
const cpForm = useForm({
  id_mapel: '',
  academic_year: '',
  semester: '',
  fase: '',
  elemen: '',
  kode_cp: '',
  judul_cp: '',
  deskripsi_cp: '',
  sumber_acuan: '',
});

const openCpModal = (cp = null) => {
  cpModal.id_cp = cp?.id_cp || null;
  cpForm.id_mapel = ctx.id_mapel;
  cpForm.academic_year = ctx.academic_year;
  cpForm.semester = ctx.semester;
  cpForm.fase = cp?.fase || '';
  cpForm.elemen = cp?.elemen || cp?.judul_cp || '';
  cpForm.kode_cp = cp?.kode_cp || `EL-${props.cps.length + 1}`;
  cpForm.judul_cp = cp?.judul_cp || '';
  cpForm.deskripsi_cp = cp?.deskripsi_cp || '';
  cpForm.sumber_acuan = cp?.sumber_acuan || '';
  cpModal.open = true;
};

const submitCp = () => {
  if (cpModal.id_cp) {
    cpForm.put(`/guru/perangkat-pembelajaran/cp/${cpModal.id_cp}`, {
      preserveScroll: true,
      onSuccess: () => { cpModal.open = false; },
    });
  } else {
    cpForm.post('/guru/perangkat-pembelajaran/cp', {
      preserveScroll: true,
      onSuccess: () => { cpModal.open = false; },
    });
  }
};

const deleteCp = (cp) => {
  if (confirm(`Hapus ${cp.kode_cp} (${cp.judul_cp})?`)) {
    router.delete(`/guru/perangkat-pembelajaran/cp/${cp.id_cp}`, { preserveScroll: true });
  }
};

// ---- Materi CP Modal ----
const matModal = reactive({ open: false, cp: null });
const matForm = useForm({
  id_tp: '',
  judul_materi: '',
  ringkasan: '',
  tautan_url: '',
  file: null,
});

const openMaterialModal = (cp, tp = null) => {
  matModal.cp = cp;
  matForm.reset();
  matForm.id_tp = tp?.id_tp || '';
  matModal.open = true;
};

const tpLinkedMaterials = (cp, tp) => {
  const ids = tp?.material_ids || [];
  return (cp?.materials || []).filter(m => ids.includes(m.id_cp_material));
};

const claimCp = (cp) => {
  if (!ctx.id_kelas) return;
  router.post(`/guru/perangkat-pembelajaran/cp/${cp.id_cp}/claim`, {
    id_kelas: ctx.id_kelas,
  }, { preserveScroll: true });
};

const releaseCp = (cp) => {
  if (!ctx.id_kelas) return;
  if (!confirm(`Lepas klaim Elemen/CP ${cp.kode_cp} di kelas ini?`)) return;
  router.delete(`/guru/perangkat-pembelajaran/cp/${cp.id_cp}/claim`, {
    data: { id_kelas: ctx.id_kelas },
    preserveScroll: true,
  });
};

// ---- Quick Task Modal per TP ----
const quickTaskModal = reactive({ open: false, cp: null, tp: null });
const quickTaskForm = useForm({
  class_ids: [],
  judul: '',
  instruksi: '',
  fungsi_asesmen: 'SUMATIF',
  jenis_kegiatan: 'TUGAS',
  bentuk_bukti: 'UPLOAD_FILE',
  status: 'AKTIF',
  deadline_mode: 'HARI_INI',
  deadline: new Date(Date.now() + 7 * 86400000).toISOString().slice(0, 16),
  allow_late_submit: true,
});

const openQuickTaskModal = (cp, tp) => {
  quickTaskModal.cp = cp;
  quickTaskModal.tp = tp;
  quickTaskForm.reset();
  quickTaskForm.status = tp?.teacher_progress && !tp.teacher_progress.gate_unlocked ? 'DRAFT' : 'AKTIF';
  quickTaskForm.class_ids = [...sameGradeClassIds.value];
  quickTaskModal.open = true;
};

const submitQuickTask = () => {
  quickTaskForm.post(`/guru/perangkat-pembelajaran/tp/${quickTaskModal.tp.id_tp}/quick-task`, {
    preserveScroll: true,
    onSuccess: () => { quickTaskModal.open = false; },
  });
};

const submitMaterial = () => {
  matForm.post(`/guru/perangkat-pembelajaran/cp/${matModal.cp.id_cp}/materi`, {
    forceFormData: true,
    preserveScroll: true,
    onSuccess: () => { matModal.open = false; },
  });
};

const deleteMaterial = (mat) => {
  if (confirm(`Hapus materi "${mat.judul_materi}"?`)) {
    router.delete(`/guru/perangkat-pembelajaran/materi/${mat.id_cp_material}`, { preserveScroll: true });
  }
};

// ---- TP Modal ----
const tpModal = reactive({ open: false, cp: null, id_tp: null });
const tpForm = useForm({
  kode_tp: '',
  deskripsi_tp: '',
  kriteria_ketercapaian: '',
  batas_kktp: null,
  target_penilaian_sumatif: 2,
  material_ids: [],
  publish_class_ids: [],
});

const openTpModal = (cp, tp = null) => {
  tpModal.cp = cp;
  tpModal.id_tp = tp?.id_tp || null;
  tpForm.kode_tp = tp?.kode_tp || `TP-${cp.urutan || 1}.${(cp.tps?.length || 0) + 1}`;
  tpForm.deskripsi_tp = tp?.deskripsi_tp || '';
  tpForm.kriteria_ketercapaian = tp?.kriteria_ketercapaian || '';
  tpForm.batas_kktp = tp?.batas_kktp ?? null;
  tpForm.target_penilaian_sumatif = tp ? (tp.slots?.length || tp.target_penilaian_sumatif || 1) : 2;
  tpForm.material_ids = tp?.material_ids ? [...tp.material_ids] : [];
  tpForm.publish_class_ids = [...sameGradeClassIds.value];
  tpModal.open = true;
};

const submitTp = () => {
  if (tpModal.id_tp) {
    tpForm.put(`/guru/perangkat-pembelajaran/tp/${tpModal.id_tp}`, {
      preserveScroll: true,
      onSuccess: () => { tpModal.open = false; },
    });
  } else {
    tpForm.post(`/guru/perangkat-pembelajaran/cp/${tpModal.cp.id_cp}/tp`, {
      preserveScroll: true,
      onSuccess: () => { tpModal.open = false; },
    });
  }
};

const deleteTp = (tp) => {
  if (confirm(`Hapus ${tp.kode_tp}?`)) {
    router.delete(`/guru/perangkat-pembelajaran/tp/${tp.id_tp}`, { preserveScroll: true });
  }
};

// ---- Slots & Class Publication Modal ----
const slotsModal = reactive({ open: false, cp: null, tp: null });
const slotsForm = useForm({
  target_class_ids: [],
  slots: [],
});

const defaultDeadlineString = () => {
  const d = new Date(Date.now() + 7 * 86400000);
  return d.toISOString().slice(0, 16);
};

const openSlotsModal = (cp, tp) => {
  slotsModal.cp = cp;
  slotsModal.tp = tp;
  slotsForm.target_class_ids = [...sameGradeClassIds.value];
  slotsForm.slots = (tp.slots || []).map(s => ({
    judul: s.judul,
    instruksi: s.instruksi || '',
    fungsi_asesmen: s.fungsi_asesmen || 'SUMATIF',
    jenis_kegiatan: s.jenis_kegiatan || 'TUGAS',
    bentuk_bukti: s.bentuk_bukti || 'UPLOAD_FILE',
    wajib_urut: s.wajib_urut !== false,
    max_file_mb: s.max_file_mb || 20,
    allowed_ext: s.allowed_ext || props.defaultAllowedExt,
    class_status: s.active_class_assignment?.status || 'DRAFT',
    deadline_mode: s.active_class_assignment?.deadline_mode || 'TANPA_BATAS',
    has_deadline: s.active_class_assignment ? s.active_class_assignment.has_deadline : false,
    allow_late_submit: s.active_class_assignment ? s.active_class_assignment.allow_late_submit : true,
    deadline: s.active_class_assignment?.deadline || defaultDeadlineString(),
    confirm_function_change: false,
  }));
  if (slotsForm.slots.length === 0) {
    addSlotRow();
  }
  slotsModal.open = true;
};

const addSlotRow = () => {
  const n = slotsForm.slots.length + 1;
  slotsForm.slots.push({
    judul: `Tugas ${n}`,
    instruksi: '',
    fungsi_asesmen: 'SUMATIF',
    jenis_kegiatan: 'TUGAS',
    bentuk_bukti: 'UPLOAD_FILE',
    wajib_urut: true,
    max_file_mb: 20,
    allowed_ext: props.defaultAllowedExt,
    class_status: 'DRAFT',
    deadline_mode: 'TANPA_BATAS',
    has_deadline: false,
    allow_late_submit: true,
    deadline: defaultDeadlineString(),
    confirm_function_change: false,
  });
};

const removeSlotRow = (idx) => {
  slotsForm.slots.splice(idx, 1);
};

const submitSlots = () => {
  slotsForm.post(`/guru/perangkat-pembelajaran/tp/${slotsModal.tp.id_tp}/slots`, {
    preserveScroll: true,
    onSuccess: () => { slotsModal.open = false; },
  });
};

// ---- Cross-TP Ulangan Harian Modal ----
const crossModal = reactive({ open: false });
const crossForm = useForm({
  id_tugas: null,
  id_mapel: '',
  id_kelas: '',
  target_class_ids: [],
  academic_year: '',
  semester: '',
  judul: '',
  deskripsi: '',
  bentuk_bukti: 'INPUT_GURU',
  status: 'AKTIF',
  has_deadline: false,
  deadline: defaultDeadlineString(),
  tp_ids: [],
});

const openCrossTpModal = (uh = null) => {
  crossForm.id_tugas = uh?.id_tugas || null;
  crossForm.id_mapel = ctx.id_mapel;
  crossForm.id_kelas = ctx.id_kelas;
  crossForm.target_class_ids = uh ? [Number(ctx.id_kelas)] : [...sameGradeClassIds.value];
  crossForm.academic_year = ctx.academic_year;
  crossForm.semester = ctx.semester;
  crossForm.judul = uh?.judul || 'Ulangan Harian Lingkup Materi';
  crossForm.deskripsi = uh?.deskripsi || '';
  crossForm.bentuk_bukti = uh?.bentuk_bukti || 'INPUT_GURU';
  crossForm.status = uh?.status || 'AKTIF';
  crossForm.has_deadline = uh?.has_deadline ?? false;
  crossForm.deadline = uh?.deadline || defaultDeadlineString();
  crossForm.tp_ids = uh?.mapped_tps ? uh.mapped_tps.map(t => t.id_tp) : [];
  crossModal.open = true;
};

const submitCrossTp = () => {
  crossForm.post('/guru/perangkat-pembelajaran/cross-tp', {
    preserveScroll: true,
    onSuccess: () => { crossModal.open = false; },
  });
};

// ---- Unified Grading & Prerequisite Dispensation Drawer ----
const gradingDrawer = reactive({
  open: false,
  loading: false,
  id_tugas: null,
  assignment: null,
  students: [],
});

const loadGradingStudents = async (idTugas) => {
  gradingDrawer.loading = true;
  try {
    const res = await fetch(`/guru/perangkat-pembelajaran/tugas/${idTugas}/submissions`, {
      headers: { Accept: 'application/json' },
    });
    const data = await res.json();
    gradingDrawer.assignment = data.assignment;
    gradingDrawer.students = (data.students || []).map(st => {
      const tpMap = {};
      (st.submission?.tp_scores || []).forEach(ts => {
        tpMap[ts.id_tp] = ts.nilai;
      });
      return {
        ...st,
        draftNilai: st.submission?.is_remedial
          ? (st.submission?.nilai_remedial ?? st.submission?.nilai ?? '')
          : (st.submission?.nilai ?? ''),
        draftFeedback: st.submission?.feedback ?? '',
        draftTpScores: tpMap,
      };
    });
  } finally {
    gradingDrawer.loading = false;
  }
};

const openGradingDrawer = (idTugas) => {
  gradingDrawer.id_tugas = idTugas;
  gradingDrawer.open = true;
  loadGradingStudents(idTugas);
};

const closeGradingDrawer = () => {
  gradingDrawer.open = false;
  router.reload({ preserveScroll: true });
};

const csrfToken = () => document.querySelector('meta[name="csrf-token"]')?.content || '';

const saveStudentGrade = async (st, action) => {
  const payload = {
    id_siswa: st.id_siswa,
    action,
    nilai: st.draftNilai === '' ? null : Number(st.draftNilai),
    nilai_remedial: action === 'REMEDIAL' ? (st.draftNilai === '' ? null : Number(st.draftNilai)) : null,
    feedback: st.draftFeedback,
    catatan_remedial: action === 'REMEDIAL' ? st.draftFeedback : null,
  };

  if (gradingDrawer.assignment?.is_cross_tp) {
    payload.tp_scores = (gradingDrawer.assignment.mapped_tps || []).map(mtp => ({
      id_tp: mtp.id_tp,
      nilai: st.draftTpScores[mtp.id_tp] === '' || st.draftTpScores[mtp.id_tp] === undefined
        ? null
        : Number(st.draftTpScores[mtp.id_tp]),
    }));
  }

  const res = await fetch(`/guru/perangkat-pembelajaran/tugas/${gradingDrawer.id_tugas}/grade`, {
    method: 'POST',
    headers: {
      'Content-Type': 'application/json',
      Accept: 'application/json',
      'X-CSRF-TOKEN': csrfToken(),
    },
    body: JSON.stringify(payload),
  });

  const data = await res.json().catch(() => ({}));
  if (res.ok) {
    window.dispatchEvent(new CustomEvent('toast', { detail: { message: data.message || 'Tersimpan!', type: 'success' } }));
    await loadGradingStudents(gradingDrawer.id_tugas);
  } else {
    window.dispatchEvent(new CustomEvent('toast', { detail: { message: data.message || 'Gagal menyimpan penilaian.', type: 'error' } }));
  }
};

const promptDispensation = async (st) => {
  const alasan = prompt(`Masukkan alasan dispensasi pembukaan kunci urutan untuk ${st.nama_siswa}:`);
  if (!alasan || alasan.trim().length < 5) {
    if (alasan !== null) {
      window.dispatchEvent(new CustomEvent('toast', { detail: { message: 'Alasan dispensasi minimal 5 karakter.', type: 'error' } }));
    }
    return;
  }

  const res = await fetch(`/guru/perangkat-pembelajaran/tugas/${gradingDrawer.id_tugas}/dispensation`, {
    method: 'POST',
    headers: {
      'Content-Type': 'application/json',
      Accept: 'application/json',
      'X-CSRF-TOKEN': csrfToken(),
    },
    body: JSON.stringify({ id_siswa: st.id_siswa, alasan: alasan.trim() }),
  });

  const data = await res.json().catch(() => ({}));
  if (res.ok) {
    window.dispatchEvent(new CustomEvent('toast', { detail: { message: data.message || 'Dispensasi diberikan.', type: 'success' } }));
    await loadGradingStudents(gradingDrawer.id_tugas);
  } else {
    window.dispatchEvent(new CustomEvent('toast', { detail: { message: data.message || 'Gagal memberi dispensasi.', type: 'error' } }));
  }
};
</script>

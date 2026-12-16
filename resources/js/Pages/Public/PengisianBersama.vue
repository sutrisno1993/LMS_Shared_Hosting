<template>
  <Head :title="`Pengisian Bersama Perangkat — ${branchName}`" />

  <div class="min-h-screen bg-slate-950 text-slate-100 py-6 px-4 sm:px-6 lg:px-8">
    <div class="max-w-7xl mx-auto space-y-6">
      <!-- Header & Progress Global -->
      <div class="rounded-2xl border border-slate-800 bg-slate-900 p-5 sm:p-6 shadow-xl">
        <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
          <div>
            <div class="text-xs font-black uppercase tracking-widest text-indigo-400">{{ branchName }} • TA {{ academicYear }}</div>
            <h1 class="text-xl sm:text-2xl font-black text-white mt-1">📚 Pengisian Bersama Perangkat Pembelajaran</h1>
            <p class="text-xs text-slate-400 mt-1">
              Kerangka <strong>CP Umum Fase → Elemen → TP</strong> berlaku global untuk seluruh guru pengampu. Materi &amp; Tugas kelas diisi masing-masing guru saat KBM.
            </p>
          </div>
          <div class="min-w-[260px] rounded-xl border border-slate-800 bg-slate-950/70 p-4">
            <div class="flex items-center justify-between text-xs font-bold mb-1.5">
              <span class="text-slate-300">Progres Kelengkapan Mapel</span>
              <span class="text-emerald-400 font-black">{{ progressSummary.complete_subjects }} / {{ progressSummary.total_subjects }} ({{ progressSummary.percent }}%)</span>
            </div>
            <div class="w-full h-2.5 rounded-full bg-slate-800 overflow-hidden">
              <div class="h-full bg-emerald-500 transition-all duration-300" :style="{ width: `${progressSummary.percent}%` }"></div>
            </div>
            <div v-if="startDate || deadline" class="text-[11px] text-amber-400 mt-1.5">
              Jadwal pengisian: {{ startDate || 'Sekarang' }} s.d. {{ deadline || 'Tanpa batas' }}
            </div>
          </div>
        </div>
      </div>

      <!-- Notifikasi Sukses / Error / Konflik Edit Bersamaan -->
      <div v-if="flashSuccess" class="rounded-xl border border-emerald-500/40 bg-emerald-500/10 px-4 py-3 text-xs font-semibold text-emerald-300 flex items-center justify-between gap-3">
        <span>✅ {{ flashSuccess }}</span>
        <button type="button" @click="dismissLocalAlert" class="text-emerald-400 hover:text-white cursor-pointer">✕</button>
      </div>

      <div v-if="activeErrorBanner" class="rounded-xl border border-rose-500/40 bg-rose-500/10 px-4 py-3 text-xs text-rose-200 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div>
          <div class="font-bold text-rose-300">⚠️ Perhatian</div>
          <div class="mt-0.5">{{ activeErrorBanner }}</div>
        </div>
        <button
          type="button"
          @click="reloadContext"
          class="px-3 py-1.5 rounded-lg bg-rose-600 hover:bg-rose-500 text-white font-bold shrink-0 cursor-pointer"
        >
          🔄 Muat Ulang Data Terbaru
        </button>
      </div>

      <!-- Jika Sudah Ditutup Admin atau Di Luar Rentang Tanggal -->
      <div v-if="isLocked" class="rounded-2xl border border-amber-500/30 bg-amber-500/10 p-10 text-center space-y-3">
        <div class="text-5xl">🔒</div>
        <h2 class="text-xl font-black text-white">Sesi Pengisian Bersama Sedang Ditutup</h2>
        <p class="text-sm text-slate-300 max-w-xl mx-auto">
          <template v-if="startDate || deadline">
            Sesi pengisian bersama hanya terbuka pada rentang tanggal <strong>{{ startDate || '-' }}</strong> s.d. <strong>{{ deadline || '-' }}</strong> saat diaktifkan Admin Kurikulum.
          </template>
          <template v-else>
            Admin Kurikulum telah mengunci kerangka CP, Elemen, dan TP global.
          </template>
          Silakan login ke akun guru masing-masing untuk mengunggah <strong>Materi Ajar</strong> dan mengelola <strong>Tugas/Penilaian</strong> kelas Anda.
        </p>
      </div>

      <template v-else>
        <!-- Daftar Progres Seluruh Mapel -->
        <div class="rounded-2xl border border-slate-800 bg-slate-900 p-5 space-y-4">
          <div class="flex flex-col md:flex-row md:items-center justify-between gap-3">
            <h2 class="text-sm font-black uppercase tracking-wider text-slate-200">📋 Daftar Progres Seluruh Mata Pelajaran</h2>
            <div class="flex flex-wrap gap-2">
              <input v-model="searchQuery" type="text" placeholder="Cari mapel..." class="bg-slate-950 border border-slate-700 rounded-xl px-3 py-1.5 text-xs text-white outline-none focus:border-indigo-500" />
              <select v-model="filterTingkat" class="bg-slate-950 border border-slate-700 rounded-xl px-3 py-1.5 text-xs text-white outline-none">
                <option value="">Semua Tingkat</option>
                <option value="X">Kelas X</option>
                <option value="XI">Kelas XI</option>
                <option value="XII">Kelas XII</option>
              </select>
              <select v-model="filterStatus" class="bg-slate-950 border border-slate-700 rounded-xl px-3 py-1.5 text-xs text-white outline-none">
                <option value="">Semua Status</option>
                <option value="BELUM">Belum Lengkap</option>
                <option value="LENGKAP">Sudah Lengkap</option>
              </select>
            </div>
          </div>

          <div class="overflow-x-auto max-h-[340px] overflow-y-auto rounded-xl border border-slate-800">
            <table class="w-full text-left border-collapse text-xs">
              <thead class="bg-slate-950 sticky top-0 z-10 text-[10px] uppercase text-slate-400">
                <tr>
                  <th class="px-3.5 py-2.5">Mata Pelajaran</th>
                  <th class="px-3 py-2.5 text-center">CP Fase</th>
                  <th class="px-3 py-2.5 text-center">Semester Ganjil</th>
                  <th class="px-3 py-2.5 text-center">Semester Genap</th>
                  <th class="px-3 py-2.5 text-center">Status</th>
                  <th class="px-3.5 py-2.5 text-right">Aksi</th>
                </tr>
              </thead>
              <tbody>
                <tr
                  v-for="sub in filteredSubjects"
                  :key="sub.id_mapel"
                  class="border-t border-slate-800/80 hover:bg-slate-800/40"
                  :class="Number(sub.id_mapel) === Number(ctx.id_mapel) ? 'bg-indigo-600/15' : ''"
                >
                  <td class="px-3.5 py-2.5">
                    <div class="font-bold text-white">{{ sub.nama_mapel }}</div>
                    <div class="text-[10px] text-slate-400">{{ sub.tingkat || 'Semua' }} • {{ sub.kategori_mapel }}</div>
                  </td>
                  <td class="px-3 py-2.5 text-center">
                    <span :class="sub.has_cp_fase ? 'text-emerald-400 font-bold' : 'text-slate-500'">
                      {{ sub.has_cp_fase ? '✓ Ada' : 'Belum' }}
                    </span>
                  </td>
                  <td class="px-3 py-2.5 text-center">
                    <span class="px-2 py-0.5 rounded-md text-[11px] font-bold" :class="sub.ganjil_tp > 0 ? 'bg-emerald-500/15 text-emerald-300' : 'bg-slate-800 text-slate-400'">
                      {{ sub.ganjil_elemen }} El • {{ sub.ganjil_tp }} TP
                    </span>
                  </td>
                  <td class="px-3 py-2.5 text-center">
                    <span class="px-2 py-0.5 rounded-md text-[11px] font-bold" :class="sub.genap_tp > 0 ? 'bg-emerald-500/15 text-emerald-300' : 'bg-slate-800 text-slate-400'">
                      {{ sub.genap_elemen }} El • {{ sub.genap_tp }} TP
                    </span>
                  </td>
                  <td class="px-3 py-2.5 text-center">
                    <span class="px-2 py-0.5 rounded-full text-[10px] font-black" :class="sub.is_complete ? 'bg-emerald-500/20 text-emerald-300' : 'bg-amber-500/20 text-amber-300'">
                      {{ sub.is_complete ? '✓ Lengkap' : 'Belum' }}
                    </span>
                  </td>
                  <td class="px-3.5 py-2.5 text-right">
                    <button
                      type="button"
                      @click="selectSubject(sub.id_mapel)"
                      class="px-3 py-1 rounded-lg text-[11px] font-bold cursor-pointer"
                      :class="Number(sub.id_mapel) === Number(ctx.id_mapel) ? 'bg-indigo-600 text-white' : 'bg-slate-800 hover:bg-slate-700 text-slate-200'"
                    >
                      {{ Number(sub.id_mapel) === Number(ctx.id_mapel) ? 'Sedang Diedit' : '✏️ Isi / Edit' }}
                    </button>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

        <!-- Editor Mapel Terpilih -->
        <div id="editor-panel" class="rounded-2xl border border-slate-800 bg-slate-900 p-5 space-y-5">
          <div class="flex flex-col lg:flex-row lg:items-end justify-between gap-4 border-b border-slate-800 pb-4">
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 flex-1">
              <div>
                <label class="block text-[10px] font-bold uppercase text-slate-400 mb-1">Mapel Aktif</label>
                <div class="px-3 py-2 rounded-xl bg-slate-950 border border-slate-800 text-sm font-black text-indigo-300 truncate">
                  {{ activeSubjectObj?.nama_mapel || '-' }}
                </div>
              </div>
              <div>
                <label class="block text-[10px] font-bold uppercase text-slate-400 mb-1">Semester Pengisian</label>
                <select v-model="ctx.semester" @change="reloadContext" class="w-full bg-slate-950 border border-slate-700 rounded-xl px-3 py-2 text-sm text-white">
                  <option value="GANJIL">Semester Ganjil</option>
                  <option value="GENAP">Semester Genap</option>
                </select>
              </div>
              <div>
                <label class="block text-[10px] font-bold uppercase text-slate-400 mb-1">Nama Guru Pengisi (Disimpan Otomatis)</label>
                <select v-model="ctx.id_guru" class="w-full bg-slate-950 border border-slate-700 rounded-xl px-3 py-2 text-sm text-white">
                  <option value="">-- Pilih Nama Anda --</option>
                  <option v-for="t in teachers" :key="t.id_guru" :value="String(t.id_guru)">{{ t.nama_guru }}</option>
                </select>
              </div>
            </div>

            <div v-if="ctx.id_mapel" class="flex flex-wrap gap-2">
              <button type="button" @click="reloadContext" :disabled="refreshing" class="px-3 py-2 rounded-xl text-xs font-bold bg-slate-800 hover:bg-slate-700 text-slate-200 disabled:opacity-50 cursor-pointer" title="Cek pembaruan terbaru dari guru lain">
                {{ refreshing ? '⏳ Memuat...' : '🔄 Segarkan' }}
              </button>
              <button type="button" @click="downloadTemplateExcel" class="px-3.5 py-2 rounded-xl text-xs font-bold bg-slate-800 hover:bg-slate-700 text-slate-200 cursor-pointer">
                📄 Download Format Excel
              </button>
              <label class="px-3.5 py-2 rounded-xl text-xs font-bold text-white inline-flex items-center gap-1.5" :class="importingExcel ? 'bg-emerald-800 cursor-wait opacity-75' : 'bg-emerald-600 hover:bg-emerald-500 cursor-pointer'">
                <span>{{ importingExcel ? '⏳ Mengimpor...' : '📥 Import Excel CP–TP' }}</span>
                <input type="file" accept=".xlsx,.xls,.csv" class="hidden" :disabled="importingExcel" @change="handleImportCpTp" />
              </label>
              <button type="button" @click="openCpModal()" class="px-4 py-2 rounded-xl text-xs font-bold bg-indigo-600 hover:bg-indigo-500 text-white cursor-pointer">
                + Tambah Elemen
              </button>
            </div>
          </div>

          <!-- Info Kolaborasi Bersamaan -->
          <div class="rounded-xl border border-indigo-500/20 bg-indigo-500/5 px-3.5 py-2 text-[11px] text-indigo-200 flex flex-wrap items-center justify-between gap-2">
            <span>🤝 Mode Kolaborasi Aman: Menambah Elemen/TP berbeda dapat dilakukan bersamaan. Jika 2 guru mengedit item yang sama persis, sistem otomatis mencegah penimpaan data.</span>
          </div>

          <!-- Langkah 1: CP Umum Fase -->
          <div class="rounded-xl border border-slate-800 bg-slate-950/60 p-4">
            <div class="flex flex-wrap items-center justify-between gap-2 mb-2">
              <div class="flex items-center gap-2 flex-wrap">
                <span class="text-xs font-black uppercase tracking-wider text-indigo-400">1️⃣ Capaian Pembelajaran (CP) Umum Fase</span>
                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold" :class="cpFaseText ? 'bg-emerald-500/20 text-emerald-300' : 'bg-amber-500/20 text-amber-300'">
                  {{ cpFaseText ? '✓ Terisi' : 'Isi CP dulu' }}
                </span>
                <span v-if="activeSubjectObj?.cp_fase_updated_display" class="text-[10px] text-slate-500">
                  Update: {{ activeSubjectObj.cp_fase_updated_display }}
                </span>
              </div>
              <button type="button" @click="saveCpFase" :disabled="savingCpFase || !ctx.id_mapel" class="px-3 py-1.5 rounded-lg text-xs font-bold bg-indigo-600 hover:bg-indigo-500 text-white disabled:opacity-50 cursor-pointer">
                {{ savingCpFase ? '⏳ Menyimpan...' : 'Simpan CP' }}
              </button>
            </div>
            <textarea v-model="cpFaseText" rows="2" placeholder="Tuliskan rumusan CP Umum Fase mapel ini..." class="w-full bg-slate-900 border border-slate-700 rounded-lg px-3 py-2 text-xs text-white"></textarea>
          </div>

          <!-- Langkah 2 & 3: Daftar Elemen & TP -->
          <div v-if="cps.length === 0" class="rounded-xl border border-dashed border-slate-700 p-8 text-center space-y-2">
            <div class="text-3xl">🧭</div>
            <div class="text-sm font-bold text-white">Belum Ada Elemen pada Semester {{ ctx.semester }}</div>
            <p class="text-xs text-slate-400">Klik <strong>+ Tambah Elemen</strong> atau <strong>Import Excel CP–TP</strong> di atas.</p>
          </div>

          <div v-for="cp in cps" :key="cp.id_cp" class="rounded-xl border border-slate-800 overflow-hidden bg-slate-950/40">
            <div class="p-4 border-b border-slate-800 bg-slate-800/40 flex flex-col sm:flex-row sm:items-start justify-between gap-3">
              <div class="space-y-1">
                <div class="flex items-center gap-2 flex-wrap">
                  <span class="px-2 py-0.5 rounded-md text-xs font-black bg-indigo-600 text-white font-mono">{{ cp.kode_cp }}</span>
                  <span v-if="cp.fase" class="px-2 py-0.5 rounded-md text-[11px] font-bold bg-indigo-500/20 text-indigo-300">Fase {{ cp.fase }}</span>
                  <span v-if="cp.updated_by_name || cp.updated_at_display" class="text-[10px] text-slate-400">
                    • {{ cp.updated_by_name ? `Oleh ${cp.updated_by_name}` : '' }} {{ cp.updated_at_display ? `(${cp.updated_at_display})` : '' }}
                  </span>
                </div>
                <h3 class="text-sm font-bold text-white">{{ cp.elemen || cp.judul_cp }}</h3>
                <p class="text-xs text-slate-300 whitespace-pre-line">{{ cp.deskripsi_cp }}</p>
              </div>
              <div class="flex items-center gap-2 shrink-0">
                <button type="button" @click="openTpModal(cp)" class="px-3 py-1.5 rounded-lg text-xs font-bold bg-emerald-600 hover:bg-emerald-500 text-white cursor-pointer">🎯 + Tambah TP</button>
                <button type="button" @click="openCpModal(cp)" class="px-2.5 py-1.5 rounded-lg text-xs font-bold bg-slate-800 hover:bg-slate-700 text-slate-200 cursor-pointer">✏️</button>
                <button type="button" @click="deleteCp(cp)" :disabled="deletingId === `cp-${cp.id_cp}`" class="px-2.5 py-1.5 rounded-lg text-xs font-bold bg-rose-500/20 hover:bg-rose-500/30 text-rose-300 disabled:opacity-50 cursor-pointer">🗑️</button>
              </div>
            </div>
            <div class="p-4 space-y-2.5">
              <div v-if="cp.tps.length === 0" class="text-xs text-slate-500 italic">Belum ada TP pada elemen ini.</div>
              <div v-for="tp in cp.tps" :key="tp.id_tp" class="rounded-lg border border-slate-800 bg-slate-900 p-3 flex flex-col sm:flex-row sm:items-start justify-between gap-3">
                <div class="space-y-1">
                  <div class="flex items-center gap-2 flex-wrap">
                    <span class="px-2 py-0.5 rounded text-[11px] font-black bg-emerald-600 text-white font-mono">{{ tp.kode_tp }}</span>
                    <span v-if="tp.batas_kktp !== null" class="text-[11px] text-slate-400">KKTP: {{ tp.batas_kktp }}</span>
                    <span class="text-[11px] text-slate-400">Target: {{ tp.target_penilaian_sumatif }} tugas</span>
                    <span v-if="tp.updated_by_name || tp.updated_at_display" class="text-[10px] text-slate-500">
                      • {{ tp.updated_by_name ? `Oleh ${tp.updated_by_name}` : '' }} {{ tp.updated_at_display ? `(${tp.updated_at_display})` : '' }}
                    </span>
                  </div>
                  <p class="text-xs text-slate-200 whitespace-pre-line">{{ tp.deskripsi_tp }}</p>
                </div>
                <div class="flex items-center gap-2 shrink-0">
                  <button type="button" @click="openTpModal(cp, tp)" class="px-2 py-1 rounded text-xs bg-slate-800 hover:bg-slate-700 text-slate-200 cursor-pointer">✏️</button>
                  <button type="button" @click="deleteTp(tp)" :disabled="deletingId === `tp-${tp.id_tp}`" class="px-2 py-1 rounded text-xs bg-rose-500/20 hover:bg-rose-500/30 text-rose-300 disabled:opacity-50 cursor-pointer">🗑️</button>
                </div>
              </div>
            </div>
          </div>
        </div>
      </template>
    </div>

    <!-- Modal Elemen -->
    <div v-if="cpModal.open" class="fixed inset-0 bg-black/70 backdrop-blur-sm z-50 flex items-center justify-center p-4">
      <form @submit.prevent="submitCp" class="w-full max-w-xl rounded-2xl border border-slate-700 bg-slate-900 overflow-hidden shadow-2xl">
        <div class="px-5 py-4 border-b border-slate-800 flex items-center justify-between">
          <h3 class="font-bold text-white text-sm">{{ cpModal.id_cp ? 'Edit Elemen' : 'Tambah Elemen' }}</h3>
          <button type="button" @click="cpModal.open = false" class="text-slate-400 hover:text-white font-bold cursor-pointer">✕</button>
        </div>
        <div class="p-5 space-y-3.5">
          <div v-if="cpForm.errors.conflict || cpForm.errors.kode_cp || cpForm.errors.elemen" class="rounded-xl border border-rose-500/40 bg-rose-500/10 p-3 text-xs text-rose-200 space-y-1">
            <div v-if="cpForm.errors.conflict">{{ cpForm.errors.conflict }}</div>
            <div v-if="cpForm.errors.kode_cp">{{ cpForm.errors.kode_cp }}</div>
            <div v-if="cpForm.errors.elemen">{{ cpForm.errors.elemen }}</div>
          </div>
          <div class="grid grid-cols-2 gap-3">
            <div>
              <label class="block text-xs font-bold text-slate-400 mb-1">Kode Elemen *</label>
              <input v-model="cpForm.kode_cp" required class="w-full bg-slate-950 border border-slate-700 rounded-xl px-3 py-2 text-sm text-white" />
            </div>
            <div>
              <label class="block text-xs font-bold text-slate-400 mb-1">Fase (Opsional)</label>
              <input v-model="cpForm.fase" placeholder="E / F" class="w-full bg-slate-950 border border-slate-700 rounded-xl px-3 py-2 text-sm text-white" />
            </div>
          </div>
          <div>
            <label class="block text-xs font-bold text-slate-400 mb-1">Nama Elemen *</label>
            <input v-model="cpForm.elemen" required class="w-full bg-slate-950 border border-slate-700 rounded-xl px-3 py-2 text-sm text-white" />
          </div>
          <div>
            <label class="block text-xs font-bold text-slate-400 mb-1">Uraian Capaian Elemen *</label>
            <textarea v-model="cpForm.deskripsi_cp" required rows="4" class="w-full bg-slate-950 border border-slate-700 rounded-xl px-3 py-2 text-sm text-white"></textarea>
          </div>
        </div>
        <div class="px-5 py-3.5 border-t border-slate-800 flex justify-end gap-2 bg-slate-950">
          <button type="button" @click="cpModal.open = false" class="px-4 py-2 rounded-xl text-xs font-bold border border-slate-700 text-slate-300 cursor-pointer">Batal</button>
          <button type="submit" :disabled="cpForm.processing" class="px-4 py-2 rounded-xl text-xs font-bold bg-indigo-600 hover:bg-indigo-500 text-white disabled:opacity-50 cursor-pointer">
            {{ cpForm.processing ? '⏳ Menyimpan...' : 'Simpan Elemen' }}
          </button>
        </div>
      </form>
    </div>

    <!-- Modal TP -->
    <div v-if="tpModal.open" class="fixed inset-0 bg-black/70 backdrop-blur-sm z-50 flex items-center justify-center p-4">
      <form @submit.prevent="submitTp" class="w-full max-w-xl rounded-2xl border border-slate-700 bg-slate-900 overflow-hidden shadow-2xl">
        <div class="px-5 py-4 border-b border-slate-800 flex items-center justify-between">
          <h3 class="font-bold text-white text-sm">{{ tpModal.id_tp ? 'Edit TP' : 'Tambah TP' }}</h3>
          <button type="button" @click="tpModal.open = false" class="text-slate-400 hover:text-white font-bold cursor-pointer">✕</button>
        </div>
        <div class="p-5 space-y-3.5">
          <div v-if="tpForm.errors.conflict || tpForm.errors.kode_tp || tpForm.errors.deskripsi_tp" class="rounded-xl border border-rose-500/40 bg-rose-500/10 p-3 text-xs text-rose-200 space-y-1">
            <div v-if="tpForm.errors.conflict">{{ tpForm.errors.conflict }}</div>
            <div v-if="tpForm.errors.kode_tp">{{ tpForm.errors.kode_tp }}</div>
            <div v-if="tpForm.errors.deskripsi_tp">{{ tpForm.errors.deskripsi_tp }}</div>
          </div>
          <div class="grid grid-cols-3 gap-3">
            <div>
              <label class="block text-xs font-bold text-slate-400 mb-1">Kode TP *</label>
              <input v-model="tpForm.kode_tp" required class="w-full bg-slate-950 border border-slate-700 rounded-xl px-3 py-2 text-sm text-white" />
            </div>
            <div>
              <label class="block text-xs font-bold text-slate-400 mb-1">KKTP</label>
              <input v-model.number="tpForm.batas_kktp" type="number" min="0" max="100" class="w-full bg-slate-950 border border-slate-700 rounded-xl px-3 py-2 text-sm text-white" />
            </div>
            <div>
              <label class="block text-xs font-bold text-slate-400 mb-1">Jumlah Tugas *</label>
              <input v-model.number="tpForm.target_penilaian_sumatif" type="number" min="1" max="15" required class="w-full bg-slate-950 border border-slate-700 rounded-xl px-3 py-2 text-sm text-white" />
            </div>
          </div>
          <div>
            <label class="block text-xs font-bold text-slate-400 mb-1">Deskripsi TP *</label>
            <textarea v-model="tpForm.deskripsi_tp" required rows="3" class="w-full bg-slate-950 border border-slate-700 rounded-xl px-3 py-2 text-sm text-white"></textarea>
          </div>
        </div>
        <div class="px-5 py-3.5 border-t border-slate-800 flex justify-end gap-2 bg-slate-950">
          <button type="button" @click="tpModal.open = false" class="px-4 py-2 rounded-xl text-xs font-bold border border-slate-700 text-slate-300 cursor-pointer">Batal</button>
          <button type="submit" :disabled="tpForm.processing" class="px-4 py-2 rounded-xl text-xs font-bold bg-emerald-600 hover:bg-emerald-500 text-white disabled:opacity-50 cursor-pointer">
            {{ tpForm.processing ? '⏳ Menyimpan...' : 'Simpan TP' }}
          </button>
        </div>
      </form>
    </div>
  </div>
</template>

<script setup>
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { ref, reactive, computed, watch, onMounted } from 'vue';
import * as XLSX from 'xlsx';

const props = defineProps({
  token: String,
  branchName: String,
  isLocked: Boolean,
  startDate: String,
  deadline: String,
  academicYear: String,
  semester: String,
  selectedMapelId: Number,
  subjects: { type: Array, default: () => [] },
  cps: { type: Array, default: () => [] },
  teachers: { type: Array, default: () => [] },
  progressSummary: { type: Object, default: () => ({ total_subjects: 0, complete_subjects: 0, percent: 0 }) },
});

const page = usePage();
const baseUrl = `/pengisian-bersama/${props.token}`;
const searchQuery = ref('');
const filterTingkat = ref('');
const filterStatus = ref('');
const refreshing = ref(false);
const savingCpFase = ref(false);
const importingExcel = ref(false);
const deletingId = ref('');
const localError = ref('');
const hideFlashSuccess = ref(false);

const ctx = reactive({
  id_mapel: props.selectedMapelId || '',
  id_guru: '',
  academic_year: props.academicYear || '2026/2027',
  semester: props.semester || 'GANJIL',
});

const STORAGE_GURU_KEY = 'lms_pengisian_bersama_guru_id';

onMounted(() => {
  try {
    const saved = window.localStorage?.getItem(STORAGE_GURU_KEY);
    if (saved && (props.teachers || []).some((t) => String(t.id_guru) === String(saved))) {
      ctx.id_guru = String(saved);
    }
  } catch (e) {
    // Ignore storage restriction
  }
});

watch(() => ctx.id_guru, (val) => {
  try {
    if (val) {
      window.localStorage?.setItem(STORAGE_GURU_KEY, String(val));
    } else {
      window.localStorage?.removeItem(STORAGE_GURU_KEY);
    }
  } catch (e) {
    // Ignore storage restriction
  }
});

const activeSubjectObj = computed(() => props.subjects.find((s) => Number(s.id_mapel) === Number(ctx.id_mapel)) || null);
const cpFaseText = ref(activeSubjectObj.value?.cp_fase_umum || '');

watch(() => activeSubjectObj.value?.cp_fase_umum, (val) => {
  cpFaseText.value = val || '';
});

const flashSuccess = computed(() => hideFlashSuccess.value ? null : page.props.flash?.success);
const activeErrorBanner = computed(() => {
  if (localError.value) return localError.value;
  if (page.props.flash?.error) return page.props.flash.error;
  const errs = page.props.errors || {};
  if (errs.conflict) return errs.conflict;
  const first = Object.values(errs)[0];
  return first || null;
});

const dismissLocalAlert = () => {
  hideFlashSuccess.value = true;
};

const filteredSubjects = computed(() => {
  return (props.subjects || []).filter((s) => {
    if (filterTingkat.value && s.tingkat !== filterTingkat.value) return false;
    if (filterStatus.value === 'LENGKAP' && !s.is_complete) return false;
    if (filterStatus.value === 'BELUM' && s.is_complete) return false;
    if (searchQuery.value && !s.nama_mapel.toLowerCase().includes(searchQuery.value.toLowerCase())) return false;
    return true;
  });
});

const reloadContext = () => {
  refreshing.value = true;
  localError.value = '';
  hideFlashSuccess.value = false;
  router.get(baseUrl, {
    id_mapel: ctx.id_mapel,
    academic_year: ctx.academic_year,
    semester: ctx.semester,
  }, {
    preserveScroll: true,
    onFinish: () => { refreshing.value = false; },
  });
};

const selectSubject = (idMapel) => {
  ctx.id_mapel = idMapel;
  reloadContext();
};

const saveCpFase = () => {
  if (savingCpFase.value || !ctx.id_mapel) return;
  savingCpFase.value = true;
  localError.value = '';
  hideFlashSuccess.value = false;
  router.post(`${baseUrl}/cp-fase`, {
    id_mapel: ctx.id_mapel,
    cp_fase_umum: cpFaseText.value,
    expected_updated_at: activeSubjectObj.value?.cp_fase_updated_at || null,
  }, {
    preserveScroll: true,
    onFinish: () => { savingCpFase.value = false; },
  });
};

const downloadTemplateExcel = () => {
  const aoa = [
    ['Kode Elemen', 'Fase', 'Nama Elemen', 'Uraian Capaian Elemen', 'Kode TP', 'Deskripsi TP', 'KKTP', 'Jumlah Tugas'],
    ['EL-1', 'E', 'Proses Bisnis Bidang TJKT', 'Peserta didik mampu memahami proses bisnis di bidang TJKT.', 'TP-1.1', 'Menjelaskan tahapan proses bisnis.', 75, 2],
    ['', '', '', '', 'TP-1.2', 'Menganalisis peluang usaha.', 75, 1],
  ];
  const ws = XLSX.utils.aoa_to_sheet(aoa);
  ws['!merges'] = [
    { s: { r: 1, c: 0 }, e: { r: 2, c: 0 } },
    { s: { r: 1, c: 1 }, e: { r: 2, c: 1 } },
    { s: { r: 1, c: 2 }, e: { r: 2, c: 2 } },
    { s: { r: 1, c: 3 }, e: { r: 2, c: 3 } },
  ];
  ws['!cols'] = [{ wch: 14 }, { wch: 8 }, { wch: 28 }, { wch: 45 }, { wch: 12 }, { wch: 40 }, { wch: 8 }, { wch: 14 }];
  const wb = XLSX.utils.book_new();
  XLSX.utils.book_append_sheet(wb, ws, 'Format_Elemen_TP');
  XLSX.writeFile(wb, 'Format_Import_Elemen_TP.xlsx');
};

const parseOptionalInt = (val) => {
  if (val === null || val === undefined || String(val).trim() === '') return null;
  const n = Number(String(val).trim());
  return Number.isFinite(n) ? Math.max(0, Math.min(100, Math.round(n))) : null;
};

const handleImportCpTp = (event) => {
  const file = event.target.files?.[0];
  if (!file || importingExcel.value) return;
  localError.value = '';
  hideFlashSuccess.value = false;
  importingExcel.value = true;

  const reader = new FileReader();
  reader.onerror = () => {
    importingExcel.value = false;
    localError.value = 'Gagal membaca berkas Excel. Pastikan file tidak rusak.';
  };
  reader.onload = (e) => {
    try {
      const wb = XLSX.read(e.target.result, { type: 'array' });
      const ws = wb.Sheets[wb.SheetNames[0]];

      if (Array.isArray(ws['!merges'])) {
        for (const merge of ws['!merges']) {
          const masterCell = ws[XLSX.utils.encode_cell(merge.s)];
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
      let lastKode = ''; let lastFase = ''; let lastElemen = ''; let lastDesc = '';
      const rows = rawRows.map((r) => {
        const rawKode = String(r.kode_cp || r['Kode Elemen'] || r['Kode CP'] || '').trim();
        const rawFase = String(r.fase || r.Fase || '').trim();
        const rawElemen = String(r.elemen || r['Nama Elemen'] || r.Elemen || '').trim();
        const rawDesc = String(r.deskripsi_cp || r['Uraian Capaian Elemen'] || r['Deskripsi CP'] || '').trim();
        if (rawKode) lastKode = rawKode;
        if (rawFase) lastFase = rawFase;
        if (rawElemen) lastElemen = rawElemen;
        if (rawDesc) lastDesc = rawDesc;
        const elemen = rawElemen || lastElemen;
        const judul_cp = String(r.judul_cp || r['Judul CP'] || elemen || 'Elemen Pembelajaran').trim();
        const rawTarget = Number(r.target_penilaian_sumatif || r['Jumlah Tugas'] || 1);
        const safeTarget = Number.isFinite(rawTarget) ? Math.max(1, Math.min(15, Math.round(rawTarget))) : 1;

        return {
          elemen,
          fase: rawFase || lastFase,
          kode_cp: rawKode || lastKode || 'EL-1',
          judul_cp,
          deskripsi_cp: rawDesc || lastDesc || judul_cp,
          kode_tp: String(r.kode_tp || r['Kode TP'] || '').trim(),
          deskripsi_tp: String(r.deskripsi_tp || r['Deskripsi TP'] || '').trim(),
          batas_kktp: parseOptionalInt(r.batas_kktp ?? r.KKTP),
          target_penilaian_sumatif: safeTarget,
        };
      }).filter((r) => r.kode_cp && (r.elemen || r.kode_tp));

      if (!rows.length) {
        importingExcel.value = false;
        localError.value = 'Tidak ada baris valid di file Excel. Gunakan tombol Download Format Excel agar kolomnya sesuai.';
        return;
      }

      router.post(`${baseUrl}/import-cp-tp`, {
        id_mapel: ctx.id_mapel,
        id_guru: ctx.id_guru || null,
        academic_year: ctx.academic_year,
        semester: ctx.semester,
        rows,
      }, {
        preserveScroll: true,
        onFinish: () => { importingExcel.value = false; },
      });
    } catch (err) {
      importingExcel.value = false;
      localError.value = 'Format berkas Excel tidak dapat dibaca. Gunakan format .xlsx/.xls/.csv yang valid.';
    }
  };
  reader.readAsArrayBuffer(file);
  event.target.value = '';
};

const cpModal = reactive({ open: false, id_cp: null });
const cpForm = useForm({
  id_mapel: '',
  id_guru: '',
  academic_year: '',
  semester: '',
  fase: '',
  elemen: '',
  kode_cp: '',
  deskripsi_cp: '',
  expected_updated_at: null,
});

const openCpModal = (cp = null) => {
  cpForm.clearErrors();
  cpModal.id_cp = cp?.id_cp || null;
  cpForm.id_mapel = ctx.id_mapel;
  cpForm.id_guru = ctx.id_guru || null;
  cpForm.academic_year = ctx.academic_year;
  cpForm.semester = ctx.semester;
  cpForm.fase = cp?.fase || '';
  cpForm.elemen = cp?.elemen || cp?.judul_cp || '';
  cpForm.kode_cp = cp?.kode_cp || `EL-${props.cps.length + 1}`;
  cpForm.deskripsi_cp = cp?.deskripsi_cp || '';
  cpForm.expected_updated_at = cp?.updated_at || null;
  cpModal.open = true;
};

const submitCp = () => {
  if (cpForm.processing) return;
  cpForm.id_guru = ctx.id_guru || null;
  hideFlashSuccess.value = false;
  if (cpModal.id_cp) {
    cpForm.put(`${baseUrl}/cp/${cpModal.id_cp}`, {
      preserveScroll: true,
      onSuccess: () => { cpModal.open = false; },
    });
  } else {
    cpForm.post(`${baseUrl}/cp`, {
      preserveScroll: true,
      onSuccess: () => { cpModal.open = false; },
    });
  }
};

const deleteCp = (cp) => {
  if (deletingId.value || !confirm(`Hapus ${cp.kode_cp}?`)) return;
  deletingId.value = `cp-${cp.id_cp}`;
  hideFlashSuccess.value = false;
  router.delete(`${baseUrl}/cp/${cp.id_cp}`, {
    preserveScroll: true,
    onFinish: () => { deletingId.value = ''; },
  });
};

const tpModal = reactive({ open: false, id_cp: null, id_tp: null });
const tpForm = useForm({
  id_guru: '',
  kode_tp: '',
  deskripsi_tp: '',
  batas_kktp: 75,
  target_penilaian_sumatif: 1,
  expected_updated_at: null,
});

const openTpModal = (cp, tp = null) => {
  tpForm.clearErrors();
  tpModal.id_cp = cp.id_cp;
  tpModal.id_tp = tp?.id_tp || null;
  tpForm.id_guru = ctx.id_guru || null;
  tpForm.kode_tp = tp?.kode_tp || `TP-${cp.tps.length + 1}`;
  tpForm.deskripsi_tp = tp?.deskripsi_tp || '';
  tpForm.batas_kktp = tp?.batas_kktp ?? 75;
  tpForm.target_penilaian_sumatif = tp?.target_penilaian_sumatif || 1;
  tpForm.expected_updated_at = tp?.updated_at || null;
  tpModal.open = true;
};

const submitTp = () => {
  if (tpForm.processing) return;
  tpForm.id_guru = ctx.id_guru || null;
  hideFlashSuccess.value = false;
  if (tpModal.id_tp) {
    tpForm.put(`${baseUrl}/tp/${tpModal.id_tp}`, {
      preserveScroll: true,
      onSuccess: () => { tpModal.open = false; },
    });
  } else {
    tpForm.post(`${baseUrl}/cp/${tpModal.id_cp}/tp`, {
      preserveScroll: true,
      onSuccess: () => { tpModal.open = false; },
    });
  }
};

const deleteTp = (tp) => {
  if (deletingId.value || !confirm(`Hapus ${tp.kode_tp}?`)) return;
  deletingId.value = `tp-${tp.id_tp}`;
  hideFlashSuccess.value = false;
  router.delete(`${baseUrl}/tp/${tp.id_tp}`, {
    preserveScroll: true,
    onFinish: () => { deletingId.value = ''; },
  });
};
</script>

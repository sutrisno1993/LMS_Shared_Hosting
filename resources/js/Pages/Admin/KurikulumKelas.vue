<template>
  <Head :title="isSimpleMode ? 'Alokasi Mengajar Guru' : 'Alokasi Mengajar & Mapel Kelas'" />

  <AppLayout
    :title="isSimpleMode ? 'Alokasi Mengajar Guru' : 'Alokasi Mengajar & Kurikulum Rombel'"
    :subtitle="viewMode === 'GURU'
      ? 'Atur penugasan Nama Guru → Mata Pelajaran yang Diampu → Di Kelas Mana Saja'
      : 'Tentukan mata pelajaran, alokasi durasi JP, dan guru penanggung jawab di tiap kelas'"
  >
    <!-- BANNER JIKA ADA JADWAL DI TIMETABLE YANG BELUM TERISI KE ID_GURU_MUTLAK -->
    <div
      v-if="unassignedWithTimetableCount > 0"
      class="mb-5 p-4 rounded-2xl border border-amber-500/30 bg-amber-500/10 flex flex-wrap items-center justify-between gap-3"
    >
      <div class="text-xs text-amber-200">
        <strong>🔄 Ditemukan {{ unassignedWithTimetableCount }} alokasi kelas-mapel</strong> yang gurunya sudah terjadwal di Timetable namun belum tertulis sebagai Guru Pengampu Utama.
      </div>
      <button
        type="button"
        @click="syncFromTimetable"
        class="px-4 py-2 rounded-xl bg-amber-500 hover:bg-amber-400 text-slate-950 font-black text-xs shadow"
      >
        ⚡ Tarik {{ unassignedWithTimetableCount }} Penugasan dari Timetable
      </button>
    </div>

    <!-- VIEW SWITCHER TABS (PER GURU VS PER KELAS) -->
    <div class="flex flex-wrap items-center justify-between gap-3 mb-6">
      <div class="flex bg-[#f1f5f9] border border-slate-200 rounded-xl p-1">
        <button
          type="button"
          @click="viewMode = 'GURU'"
          class="px-4 py-2 rounded-lg text-xs font-bold transition-all flex items-center gap-2"
          :class="viewMode === 'GURU' ? 'bg-indigo-600 text-white shadow' : 'text-slate-600 hover:text-slate-900'"
        >
          <span>👨‍🏫</span> Per Guru (Guru → Mapel → Kelas)
        </button>
        <button
          type="button"
          @click="viewMode = 'KELAS'"
          class="px-4 py-2 rounded-lg text-xs font-bold transition-all flex items-center gap-2"
          :class="viewMode === 'KELAS' ? 'bg-indigo-600 text-white shadow' : 'text-slate-600 hover:text-slate-900'"
        >
          <span>🏫</span> Per Kelas (Rombel)
        </button>
      </div>

      <div v-if="viewMode === 'GURU'" class="flex flex-wrap items-center gap-2.5">
        <select
          v-model="guruFilterMode"
          class="bg-[#f1f5f9] border border-slate-200 rounded-xl px-3 py-2 text-xs text-slate-900 outline-none focus:border-indigo-500"
        >
          <option value="ALL">Semua Guru ({{ (teacherAllocations || []).length }})</option>
          <option value="ASSIGNED">Sudah Ada Kelas</option>
          <option value="UNASSIGNED">Belum Ada Kelas</option>
        </select>
        <input
          v-model="guruSearch"
          type="text"
          placeholder="🔍 Cari guru, mapel, atau kelas..."
          class="bg-[#f1f5f9] border border-slate-200 rounded-xl px-4 py-2 text-xs text-slate-900 placeholder-slate-500 outline-none focus:border-indigo-500 w-64"
        />
      </div>
    </div>

    <!-- ======================================================================= -->
    <!-- VIEW 1: TAMPILAN PER GURU (NAMA GURU -> DAFTAR MAPEL -> DI KELAS MANA)  -->
    <!-- ======================================================================= -->
    <div v-if="viewMode === 'GURU'" class="rounded-2xl border border-slate-200 overflow-hidden" style="background: var(--card)">
      <div class="overflow-x-auto">
        <table class="w-full text-left">
          <thead>
            <tr class="border-b border-slate-200 bg-black/25">
              <th class="px-5 py-3.5 text-[10px] font-bold text-slate-600 uppercase tracking-wider w-64">Nama Guru</th>
              <th class="px-5 py-3.5 text-[10px] font-bold text-slate-600 uppercase tracking-wider">Daftar Mapel Diampu &amp; Kelas yang Diajar</th>
              <th class="px-5 py-3.5 text-[10px] font-bold text-slate-600 uppercase tracking-wider w-36 text-center">Total Beban</th>
              <th class="px-5 py-3.5 text-[10px] font-bold text-slate-600 uppercase tracking-wider w-40 text-right">Aksi</th>
            </tr>
          </thead>
          <tbody>
            <tr v-if="filteredTeacherAllocations.length === 0">
              <td colspan="4" class="px-5 py-12 text-center text-sm text-slate-500">
                Tidak ada data guru sesuai pencarian.
              </td>
            </tr>
            <tr
              v-for="guru in filteredTeacherAllocations"
              :key="guru.id_guru"
              class="border-b border-slate-200 hover:bg-white/[0.02] transition-colors align-top"
            >
              <!-- Kolom 1: Nama Guru -->
              <td class="px-5 py-4">
                <div class="font-bold text-sm text-slate-900">{{ guru.nama_guru }}</div>
                <div class="text-[11px] text-slate-500 font-mono mt-0.5">Kode: {{ guru.kode_guru || '-' }}</div>
              </td>

              <!-- Kolom 2: Daftar Mapel & Kelas -->
              <td class="px-5 py-4">
                <div v-if="guru.subjects && guru.subjects.length > 0" class="space-y-2.5">
                  <!-- Mapel yang sudah memiliki kelas aktif ditampilkan utama -->
                  <div
                    v-for="sub in getVisibleSubjects(guru)"
                    :key="guru.id_guru + '-' + sub.id_mapel"
                    class="p-3 rounded-xl bg-black/20 border border-slate-200 flex flex-col sm:flex-row sm:items-center justify-between gap-2.5"
                  >
                    <div class="space-y-1.5 flex-1">
                      <div class="flex items-center gap-2">
                        <span class="text-xs font-bold text-indigo-300">📚 {{ sub.nama_mapel }}</span>
                        <span class="text-[10px] px-1.5 py-0.5 rounded bg-slate-100 text-slate-600">{{ sub.kategori_mapel }}</span>
                      </div>

                      <!-- Daftar Kelas untuk Mapel ini -->
                      <div v-if="sub.classes && sub.classes.length > 0" class="flex flex-wrap gap-1.5">
                        <span
                          v-for="cls in sub.classes"
                          :key="cls.id_class_subject"
                          class="group/chip inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-emerald-500/10 border border-emerald-500/25 text-emerald-300 text-[11px] font-bold"
                        >
                          <span>🏫 {{ cls.nama_kelas }}</span>
                          <span class="text-[10px] text-emerald-400/80 font-mono">({{ cls.durasi_jp }} JP)</span>
                          <button
                            v-if="isSimpleMode"
                            type="button"
                            @click="openSubstituteFromGuruView(guru, sub, cls)"
                            class="hidden group-hover/chip:inline-flex ml-0.5 px-1.5 py-0.5 rounded bg-amber-500 text-slate-950 text-[9px] font-black transition-all"
                            title="Buka sesi untuk Guru Pengganti hari ini bila guru utama berhalangan"
                          >
                            🔄 Ganti Guru
                          </button>
                        </span>
                      </div>
                      <div v-else class="text-[11px] text-slate-600 italic">
                        Mapel kandidat (belum dijadwalkan di kelas — klik "Pilih Kelas" jika ingin menambahkan)
                      </div>
                    </div>

                    <button
                      type="button"
                      @click="openTeacherAssignModal(guru, sub)"
                      class="self-start sm:self-center px-3 py-1.5 rounded-lg bg-indigo-500/15 hover:bg-indigo-600 text-indigo-300 hover:text-slate-900 border border-indigo-500/25 text-[11px] font-bold transition-all whitespace-nowrap"
                    >
                      ✏️ Pilih Kelas
                    </button>
                  </div>

                  <!-- Tombol Tampilkan/Sembunyikan Mapel Kandidat 0-Kelas (jika guru sudah punya kelas aktif) -->
                  <div v-if="getEmptyCandidateCount(guru) > 0 && guru.total_kelas > 0" class="pt-0.5">
                    <button
                      type="button"
                      @click="toggleCandidateSubjects(guru.id_guru)"
                      class="text-[11px] font-semibold text-slate-600 hover:text-indigo-300 transition-colors flex items-center gap-1"
                    >
                      <span>{{ expandedCandidates[guru.id_guru] ? '▴ Sembunyikan' : '▾ Lihat' }} {{ getEmptyCandidateCount(guru) }} mapel kandidat lainnya (0 kelas)</span>
                    </button>
                  </div>
                </div>

                <div v-else class="text-xs text-slate-500 italic py-1">
                  Belum memiliki mapel &amp; kelas yang diampu.
                </div>
              </td>

              <!-- Kolom 3: Total Beban -->
              <td class="px-5 py-4 text-center">
                <div class="inline-flex flex-col items-center px-3 py-1.5 rounded-xl bg-slate-100 border border-slate-200">
                  <span class="text-sm font-black text-slate-900 font-mono">{{ guru.total_kelas }} Kelas</span>
                  <span class="text-[10px] font-bold text-emerald-400 font-mono">{{ guru.total_jp }} JP / Mgg</span>
                </div>
              </td>

              <!-- Kolom 4: Aksi -->
              <td class="px-5 py-4 text-right">
                <button
                  type="button"
                  @click="openTeacherAssignModal(guru, null)"
                  class="px-3 py-2 bg-indigo-600 hover:bg-indigo-500 text-white rounded-xl text-[11px] font-bold shadow-md shadow-indigo-600/20 transition-all"
                >
                  ➕ Mapel &amp; Kelas
                </button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    <!-- ======================================================================= -->
    <!-- VIEW 2: TAMPILAN PER KELAS (ROMBEL)                                     -->
    <!-- ======================================================================= -->
    <template v-else>
      <div class="rounded-2xl border border-slate-200 p-5 mb-6 flex flex-wrap items-center justify-between gap-4" style="background: var(--card)">
        <div class="flex flex-wrap items-center gap-3">
          <div>
            <label class="block text-[10px] font-bold text-slate-500 uppercase mb-1">Pilih Kelas</label>
            <select
              v-model="kelasId"
              @change="changeClass"
              class="bg-[#f8fafc] border border-slate-200 rounded-xl px-4 py-2 text-sm font-bold text-slate-900 outline-none focus:border-indigo-500 min-w-[200px]"
            >
              <option v-for="cls in classes" :key="cls.id_kelas" :value="cls.id_kelas">
                {{ cls.nama_kelas }} ({{ cls.shift_operasional }})
              </option>
            </select>
          </div>

          <div class="pt-4">
            <button
              @click="openAddModal"
              :disabled="!kelasId"
              class="px-4 py-2 bg-indigo-600 hover:bg-indigo-500 text-white rounded-xl text-xs font-bold shadow-lg shadow-indigo-500/20 disabled:opacity-50"
            >
              ➕ Tambah Mapel ke Kelas Ini
            </button>
          </div>
        </div>

        <div class="flex flex-wrap items-end gap-2 bg-black/20 p-3 rounded-xl border border-slate-200">
          <div>
            <label class="block text-[10px] font-bold text-slate-600 uppercase mb-1">Salin Struktur dari Kelas Lain</label>
            <select
              v-model="copySourceId"
              class="bg-[#f8fafc] border border-slate-200 rounded-lg px-3 py-1.5 text-xs text-slate-900 outline-none focus:border-indigo-500"
            >
              <option value="">-- Pilih Kelas Sumber --</option>
              <option
                v-for="cls in classes.filter(c => c.id_kelas !== kelasId)"
                :key="cls.id_kelas"
                :value="cls.id_kelas"
              >
                {{ cls.nama_kelas }}
              </option>
            </select>
          </div>
          <button
            @click="copyFromClass"
            :disabled="!copySourceId || !kelasId"
            class="px-3 py-1.5 bg-emerald-600/20 hover:bg-emerald-600 text-emerald-300 hover:text-slate-900 border border-emerald-500/30 rounded-lg text-xs font-bold transition-all disabled:opacity-40"
          >
            📋 Salin Alokasi
          </button>
        </div>
      </div>

      <div class="rounded-2xl border border-slate-200 overflow-hidden" style="background: var(--card)">
        <div class="p-5 border-b border-slate-200 flex items-center justify-between bg-slate-100">
          <div class="font-bold text-sm">
            Daftar Mata Pelajaran Kelas ({{ allocations.length }} Mapel • Total {{ totalJp }} JP/Minggu)
          </div>
        </div>

        <div class="overflow-x-auto">
          <table class="w-full text-left">
            <thead>
              <tr class="border-b border-slate-200 bg-black/20">
                <th class="px-5 py-3.5 text-[10px] font-semibold text-slate-500 uppercase tracking-wider">Mata Pelajaran</th>
                <th class="px-5 py-3.5 text-[10px] font-semibold text-slate-500 uppercase tracking-wider">Durasi JP / Minggu</th>
                <th class="px-5 py-3.5 text-[10px] font-semibold text-slate-500 uppercase tracking-wider">Guru Pengajar / Utama</th>
                <th class="px-5 py-3.5 text-[10px] font-semibold text-slate-500 uppercase tracking-wider">Slot Timetable</th>
                <th class="px-5 py-3.5 text-[10px] font-semibold text-slate-500 uppercase tracking-wider text-right">Aksi</th>
              </tr>
            </thead>
            <tbody>
              <tr v-if="allocations.length === 0">
                <td colspan="5" class="px-5 py-12 text-center text-sm text-slate-500">
                  Kelas ini belum memiliki alokasi mata pelajaran. Klik "Tambah Mapel" atau salin dari kelas lain.
                </td>
              </tr>
              <tr
                v-for="item in allocations"
                :key="item.id_class_subject"
                class="border-b border-slate-200 hover:bg-slate-100 transition-colors"
              >
                <td class="px-5 py-3.5">
                  <div class="font-bold text-sm text-slate-900">{{ item.subject?.nama_mapel }}</div>
                  <div class="text-[11px] text-slate-600">
                    {{ item.subject?.kategori_mapel }} • KKM {{ item.subject?.kkm ?? 75 }}
                  </div>
                </td>
                <td class="px-5 py-3.5">
                  <span class="px-2.5 py-1 rounded-lg bg-indigo-500/10 text-indigo-300 border border-indigo-500/20 font-mono text-xs font-bold">
                    {{ item.durasi_jp }} JP
                  </span>
                </td>
                <td class="px-5 py-3.5 text-xs">
                  <span v-if="item.guru_mutlak" class="text-emerald-400 font-semibold">
                    👨‍🏫 {{ item.guru_mutlak.nama_guru }}
                  </span>
                  <span v-else class="text-slate-500 italic">Belum diatur</span>
                </td>
                <td class="px-5 py-3.5 text-xs text-slate-700">
                  {{ item.timetables_count ?? 0 }} slot terjadwal
                </td>
                <td class="px-5 py-3.5 text-right">
                  <div class="inline-flex items-center gap-1.5">
                    <button
                      v-if="isSimpleMode"
                      @click="openSubstituteModal(item)"
                      class="px-2.5 py-1.5 bg-amber-500/10 hover:bg-amber-500 hover:text-black text-amber-300 text-[11px] font-bold rounded-lg border border-amber-500/20"
                    >
                      🔄 Inval
                    </button>
                    <button
                      @click="openEditModal(item)"
                      class="px-2.5 py-1.5 bg-indigo-500/10 hover:bg-indigo-500 hover:text-slate-900 text-indigo-400 text-[11px] font-bold rounded-lg border border-indigo-500/20"
                    >
                      ✏️ Ubah
                    </button>
                    <button
                      @click="deleteAllocation(item)"
                      class="px-2.5 py-1.5 bg-rose-500/10 hover:bg-rose-500 hover:text-slate-900 text-rose-400 text-[11px] font-bold rounded-lg border border-rose-500/20"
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
    </template>

    <!-- ======================================================================= -->
    <!-- MODAL ATUR MENGAJAR PER GURU (PILIH MAPEL & CHECKLIST BANYAK KELAS)     -->
    <!-- ======================================================================= -->
    <div v-if="showTeacherAssignModal" class="fixed inset-0 z-[100] bg-black/70 backdrop-blur-sm flex items-center justify-center p-4">
      <div class="bg-[#f1f5f9] border border-slate-200 rounded-2xl w-full max-w-2xl max-h-[90vh] flex flex-col overflow-hidden shadow-2xl">
        <div class="px-6 py-4 border-b border-slate-200 bg-indigo-600/20 flex items-center justify-between">
          <div>
            <h3 class="font-black text-base text-slate-900">👨‍🏫 Atur Kelas Mengajar — {{ activeGuruForAssign?.nama_guru }}</h3>
            <p class="text-[11px] text-indigo-200/80">Pilih mata pelajaran lalu centang kelas-kelas yang diajar guru ini.</p>
          </div>
          <button @click="showTeacherAssignModal = false" class="text-slate-600 hover:text-slate-900 text-xl font-bold">×</button>
        </div>

        <form @submit.prevent="submitTeacherAssign" class="p-6 space-y-4 overflow-y-auto">
          <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
            <div class="sm:col-span-2">
              <label class="block text-[11px] uppercase font-bold text-slate-600 mb-1.5">Mata Pelajaran *</label>
              <select
                v-model="teacherAssignForm.id_mapel"
                @change="onTeacherSubjectSelectChange"
                required
                class="w-full bg-[#f8fafc] border border-slate-200 rounded-xl px-3.5 py-2.5 text-sm text-slate-900 outline-none focus:border-indigo-500"
              >
                <option value="" disabled>-- Pilih Mata Pelajaran --</option>
                <optgroup v-if="guruOwnSubjects.length > 0" label="Mapel yang Diampu Guru Ini">
                  <option v-for="s in guruOwnSubjects" :key="'own-'+s.id_mapel" :value="s.id_mapel">
                    ⭐ {{ s.nama_mapel }} ({{ s.kategori_mapel }})
                  </option>
                </optgroup>
                <optgroup label="Semua Mata Pelajaran Aktif">
                  <option v-for="s in subjects" :key="'all-s-'+s.id_mapel" :value="s.id_mapel">
                    {{ s.nama_mapel }} ({{ s.kategori_mapel }})
                  </option>
                </optgroup>
              </select>
            </div>

            <div>
              <label class="block text-[11px] uppercase font-bold text-slate-600 mb-1.5">Durasi (JP / Sesi) *</label>
              <input
                v-model.number="teacherAssignForm.durasi_jp"
                type="number"
                min="1"
                max="24"
                required
                class="w-full bg-[#f8fafc] border border-slate-200 rounded-xl px-3.5 py-2.5 text-sm text-slate-900 font-mono outline-none focus:border-indigo-500"
              />
            </div>
          </div>

          <!-- Filter & Checklist Kelas -->
          <div>
            <div class="flex flex-wrap items-center justify-between gap-2 mb-2">
              <label class="text-[11px] uppercase font-bold text-slate-600">
                Mengajar di Kelas Mana Saja? (<span class="text-emerald-400">{{ teacherAssignForm.kelas_ids.length }} kelas dipilih</span>)
              </label>
              <div class="flex items-center gap-2">
                <select
                  v-model="modalTingkatFilter"
                  class="bg-[#f8fafc] border border-slate-200 rounded-lg px-2.5 py-1 text-xs text-slate-900 outline-none"
                >
                  <option value="">Semua Tingkat</option>
                  <option v-for="t in tingkatList" :key="t" :value="t">Tingkat {{ t }}</option>
                </select>
                <button
                  type="button"
                  @click="selectAllFilteredClasses"
                  class="px-2.5 py-1 rounded-lg bg-indigo-500/15 hover:bg-indigo-500/30 text-indigo-300 text-[11px] font-bold"
                >
                  Pilih Semua
                </button>
                <button
                  type="button"
                  @click="teacherAssignForm.kelas_ids = []"
                  class="px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-slate-100 text-slate-600 text-[11px] font-bold"
                >
                  Reset
                </button>
              </div>
            </div>

            <div class="max-h-64 overflow-y-auto grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-2 p-3 rounded-xl bg-black/25 border border-slate-200">
              <label
                v-for="cls in filteredClassesForModal"
                :key="cls.id_kelas"
                class="flex items-start gap-2.5 p-2.5 rounded-xl border text-xs cursor-pointer transition-all"
                :class="teacherAssignForm.kelas_ids.includes(cls.id_kelas)
                  ? 'bg-emerald-500/15 border-emerald-500/50 text-white'
                  : 'bg-white/[0.02] border-slate-200 text-slate-700 hover:bg-slate-100'"
              >
                <input
                  type="checkbox"
                  :value="cls.id_kelas"
                  v-model="teacherAssignForm.kelas_ids"
                  class="mt-0.5 rounded bg-slate-800 border-slate-200 text-emerald-500"
                />
                <div class="min-w-0 flex-1">
                  <div class="font-bold truncate">{{ cls.nama_kelas }}</div>
                  <div class="text-[10px] text-slate-600">{{ cls.shift_operasional }} {{ cls.tingkat ? `• ${cls.tingkat}` : '' }}</div>
                  <div
                    v-if="getOtherOwnerName(cls.id_kelas)"
                    class="text-[10px] mt-0.5 truncate"
                    :class="isSelectedTeacherSubjectProduktif ? 'text-emerald-400' : 'text-amber-300'"
                    :title="isSelectedTeacherSubjectProduktif ? `Multi-guru produktif bersama ${getOtherOwnerName(cls.id_kelas)}` : `Saat ini dipegang oleh ${getOtherOwnerName(cls.id_kelas)}`"
                  >
                    {{ isSelectedTeacherSubjectProduktif ? `👥 Juga diampu: ${getOtherOwnerName(cls.id_kelas)}` : `⚠️ Saat ini: ${getOtherOwnerName(cls.id_kelas)}` }}
                  </div>
                </div>
              </label>
            </div>
          </div>

          <div class="pt-4 border-t border-slate-200 flex justify-end gap-2">
            <button type="button" @click="showTeacherAssignModal = false" class="px-4 py-2 bg-slate-100 hover:bg-slate-100 rounded-xl text-xs font-bold text-slate-700">
              Batal
            </button>
            <button type="submit" :disabled="teacherAssignForm.processing || !teacherAssignForm.id_mapel" class="px-5 py-2 bg-indigo-600 hover:bg-indigo-500 rounded-xl text-xs font-bold text-white shadow-lg shadow-indigo-600/20 disabled:opacity-50">
              {{ teacherAssignForm.processing ? 'Menyimpan...' : '💾 Simpan Kelas Mengajar' }}
            </button>
          </div>
        </form>
      </div>
    </div>

    <!-- MODAL TAMBAH / EDIT ALOKASI (VIEW PER KELAS) -->
    <div v-if="showModal" class="fixed inset-0 z-[100] bg-black/70 backdrop-blur-sm flex items-center justify-center p-4">
      <div class="bg-[#f1f5f9] border border-slate-200 rounded-2xl w-full max-w-md overflow-hidden shadow-2xl">
        <div class="px-6 py-4 border-b border-slate-200 bg-indigo-600/20 flex items-center justify-between">
          <h3 class="font-black text-base text-slate-900">Atur Alokasi Mapel Kelas</h3>
          <button @click="showModal = false" class="text-slate-600 hover:text-slate-900 text-xl font-bold">×</button>
        </div>

        <form @submit.prevent="submitForm" class="p-6 space-y-4">
          <div>
            <label class="block text-[11px] uppercase font-bold text-slate-600 mb-1.5">Mata Pelajaran *</label>
            <select
              v-model="form.id_mapel"
              required
              class="w-full bg-[#f8fafc] border border-slate-200 rounded-xl px-3.5 py-2.5 text-sm text-slate-900 outline-none focus:border-indigo-500"
            >
              <option value="" disabled>-- Pilih Mata Pelajaran --</option>
              <option v-for="s in subjects" :key="s.id_mapel" :value="s.id_mapel">
                {{ s.nama_mapel }} ({{ s.kategori_mapel }})
              </option>
            </select>
          </div>

          <div>
            <label class="block text-[11px] uppercase font-bold text-slate-600 mb-1.5">Alokasi Durasi (JP / Minggu) *</label>
            <input
              v-model.number="form.durasi_jp"
              type="number"
              min="1"
              max="24"
              required
              class="w-full bg-[#f8fafc] border border-slate-200 rounded-xl px-3.5 py-2.5 text-sm text-slate-900 outline-none focus:border-indigo-500 font-mono"
            />
          </div>

          <div>
            <label class="block text-[11px] uppercase font-bold text-slate-600 mb-1.5">Guru Pengampu / Utama *</label>
            <select
              v-model="form.id_guru_mutlak"
              class="w-full bg-[#f8fafc] border border-slate-200 rounded-xl px-3.5 py-2.5 text-sm text-slate-900 outline-none focus:border-indigo-500"
            >
              <option :value="null">-- Pilih Guru --</option>
              <optgroup v-if="qualifiedTeachers.length > 0" label="Guru Pengampu Mapel Ini (Rekomendasi)">
                <option v-for="t in qualifiedTeachers" :key="'q-'+t.id_guru" :value="t.id_guru">
                  ⭐ {{ t.nama_guru }} (Kode: {{ t.kode_guru }})
                </option>
              </optgroup>
              <optgroup label="Semua Guru Aktif">
                <option v-for="t in teachers" :key="'all-'+t.id_guru" :value="t.id_guru">
                  {{ t.nama_guru }} (Kode: {{ t.kode_guru }})
                </option>
              </optgroup>
            </select>
          </div>

          <div class="pt-4 border-t border-slate-200 flex justify-end gap-2">
            <button type="button" @click="showModal = false" class="px-4 py-2 bg-slate-100 hover:bg-slate-100 rounded-xl text-xs font-bold text-slate-700">
              Batal
            </button>
            <button type="submit" :disabled="form.processing" class="px-5 py-2 bg-indigo-600 hover:bg-indigo-500 rounded-xl text-xs font-bold text-white disabled:opacity-50">
              {{ form.processing ? 'Menyimpan...' : 'Simpan Alokasi' }}
            </button>
          </div>
        </form>
      </div>
    </div>

    <!-- MODAL BUKA SESI GURU PENGGANTI (INVAL - MODE SEDERHANA) -->
    <div v-if="showSubstituteModal" class="fixed inset-0 z-[100] bg-black/70 backdrop-blur-sm flex items-center justify-center p-4">
      <div class="bg-[#f1f5f9] border border-slate-200 rounded-2xl w-full max-w-md overflow-hidden shadow-2xl">
        <div class="px-6 py-4 border-b border-slate-200 bg-amber-500/20 flex items-center justify-between">
          <h3 class="font-black text-base text-slate-900">🔄 Buka Sesi Guru Pengganti (Inval)</h3>
          <button @click="showSubstituteModal = false" class="text-slate-600 hover:text-slate-900 text-xl font-bold">×</button>
        </div>

        <form @submit.prevent="submitSubstitute" class="p-6 space-y-4">
          <div class="p-3 rounded-xl bg-amber-500/10 border border-amber-500/20 text-xs text-amber-200 space-y-1">
            <div>Kelas &amp; Mapel: <strong class="text-slate-900">{{ selectedAllocationForSub?.label }}</strong></div>
            <div>Guru Utama: <strong>{{ selectedAllocationForSub?.guru_utama || 'Belum diatur' }}</strong></div>
            <div class="text-[11px] text-amber-300/80">Sesi dibuka hari ini (AKTIF) dan jam mengajar tercatat atas nama Guru Pengganti.</div>
          </div>

          <div>
            <label class="block text-[11px] uppercase font-bold text-slate-600 mb-1.5">Pilih Guru Pengganti *</label>
            <select
              v-model="substituteForm.id_guru_pengganti"
              required
              class="w-full bg-[#f8fafc] border border-slate-200 rounded-xl px-3.5 py-2.5 text-sm text-slate-900 outline-none focus:border-amber-500"
            >
              <option value="" disabled>-- Pilih Guru Pengganti --</option>
              <option v-for="t in teachers" :key="'sub-'+t.id_guru" :value="t.id_guru">
                {{ t.nama_guru }} (Kode: {{ t.kode_guru }})
              </option>
            </select>
          </div>

          <div>
            <label class="block text-[11px] uppercase font-bold text-slate-600 mb-1.5">Catatan / Materi Awal (Opsional)</label>
            <input
              v-model="substituteForm.materi_log"
              type="text"
              placeholder="Contoh: Menggantikan Guru Utama (Izin/Sakit)"
              class="w-full bg-[#f8fafc] border border-slate-200 rounded-xl px-3.5 py-2.5 text-xs text-slate-900 outline-none focus:border-amber-500"
            />
          </div>

          <div class="pt-4 border-t border-slate-200 flex justify-end gap-2">
            <button type="button" @click="showSubstituteModal = false" class="px-4 py-2 bg-slate-100 hover:bg-slate-100 rounded-xl text-xs font-bold text-slate-700">
              Batal
            </button>
            <button type="submit" :disabled="substituteForm.processing" class="px-5 py-2 bg-amber-500 hover:bg-amber-400 rounded-xl text-xs font-black text-black disabled:opacity-50">
              {{ substituteForm.processing ? 'Membuka...' : '🚀 Buka Sesi Pengganti' }}
            </button>
          </div>
        </form>
      </div>
    </div>
  </AppLayout>
</template>

<script setup>
import { ref, computed } from 'vue';
import { Head, useForm, usePage, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';

const props = defineProps({
  classes: Array,
  selectedKelasId: Number,
  allocations: Array,
  subjects: Array,
  teachers: Array,
  teacherAllocations: Array,
  classSubjectOwners: Array,
  unassignedWithTimetableCount: { type: Number, default: 0 },
});

const syncFromTimetable = () => {
  router.post('/admin/kurikulum-kelas/sync-from-timetable', {}, { preserveScroll: true });
};

const page = usePage();
const isSimpleMode = computed(() => page.props.app?.settings?.operation_mode === 'SIMPLE');

// Jika dibuka dengan query ?id_kelas=... (mis. dari tombol di Master Kelas), tampilkan tab KELAS; selain itu default ke GURU
const hasExplicitKelasQuery = typeof window !== 'undefined' && window.location.search.includes('id_kelas=');
const viewMode = ref(hasExplicitKelasQuery ? 'KELAS' : 'GURU');

// ---- State Tampilan Per Guru ----
const guruSearch = ref('');
const guruFilterMode = ref('ALL');
const expandedCandidates = ref({});

const getEmptyCandidateCount = (guru) => {
  return (guru.subjects || []).filter((s) => !s.classes || s.classes.length === 0).length;
};

const getVisibleSubjects = (guru) => {
  const subs = guru.subjects || [];
  if (guru.total_kelas === 0 || expandedCandidates.value[guru.id_guru] || guruSearch.value) {
    return subs;
  }
  return subs.filter((s) => s.classes && s.classes.length > 0);
};

const toggleCandidateSubjects = (idGuru) => {
  expandedCandidates.value[idGuru] = !expandedCandidates.value[idGuru];
};
const showTeacherAssignModal = ref(false);
const activeGuruForAssign = ref(null);
const modalTingkatFilter = ref('');

const teacherAssignForm = useForm({
  id_guru: null,
  id_mapel: '',
  durasi_jp: 2,
  kelas_ids: [],
});

const filteredTeacherAllocations = computed(() => {
  return (props.teacherAllocations || []).filter((g) => {
    if (guruFilterMode.value === 'ASSIGNED' && g.total_kelas === 0) return false;
    if (guruFilterMode.value === 'UNASSIGNED' && g.total_kelas > 0) return false;

    if (!guruSearch.value) return true;
    const q = guruSearch.value.toLowerCase();
    const matchGuru = g.nama_guru?.toLowerCase().includes(q) || String(g.kode_guru || '').toLowerCase().includes(q);
    const matchSubOrCls = (g.subjects || []).some((s) =>
      s.nama_mapel?.toLowerCase().includes(q) ||
      (s.classes || []).some((c) => c.nama_kelas?.toLowerCase().includes(q))
    );
    return matchGuru || matchSubOrCls;
  });
});

const guruOwnSubjects = computed(() => activeGuruForAssign.value?.subjects || []);

const tingkatList = computed(() => {
  const s = new Set((props.classes || []).map((c) => c.tingkat).filter(Boolean));
  return Array.from(s).sort();
});

const filteredClassesForModal = computed(() => {
  return (props.classes || []).filter((c) => {
    if (modalTingkatFilter.value && c.tingkat !== modalTingkatFilter.value) return false;
    return true;
  });
});

const loadAssignedClassesForSubject = (idGuru, idMapel) => {
  if (!idGuru || !idMapel) {
    teacherAssignForm.kelas_ids = [];
    return;
  }
  const owned = (props.classSubjectOwners || []).filter(
    (o) => Number(o.id_guru_mutlak) === Number(idGuru) && Number(o.id_mapel) === Number(idMapel)
  );
  teacherAssignForm.kelas_ids = owned.map((o) => o.id_kelas);
  if (owned.length > 0) {
    teacherAssignForm.durasi_jp = owned[0].durasi_jp || 2;
  }
};

const openTeacherAssignModal = (guru, sub = null) => {
  activeGuruForAssign.value = guru;
  modalTingkatFilter.value = '';
  teacherAssignForm.id_guru = guru.id_guru;
  const initialMapelId = sub ? sub.id_mapel : (guru.subjects?.[0]?.id_mapel || '');
  teacherAssignForm.id_mapel = initialMapelId;
  teacherAssignForm.durasi_jp = sub?.default_jp || 2;
  loadAssignedClassesForSubject(guru.id_guru, initialMapelId);
  showTeacherAssignModal.value = true;
};

const onTeacherSubjectSelectChange = () => {
  loadAssignedClassesForSubject(teacherAssignForm.id_guru, teacherAssignForm.id_mapel);
};

const selectAllFilteredClasses = () => {
  const ids = new Set(teacherAssignForm.kelas_ids);
  filteredClassesForModal.value.forEach((c) => ids.add(c.id_kelas));
  teacherAssignForm.kelas_ids = Array.from(ids);
};

const isSelectedTeacherSubjectProduktif = computed(() => {
  if (!teacherAssignForm.id_mapel) return false;
  const sub = (props.subjects || []).find((s) => Number(s.id_mapel) === Number(teacherAssignForm.id_mapel));
  if (!sub) return false;
  const kat = (sub.kategori_mapel || '').toLowerCase();
  return kat.includes('kejuruan') || kat.includes('produktif') || !!sub.grup_rapor_produktif;
});

const getOtherOwnerName = (idKelas) => {
  if (!teacherAssignForm.id_mapel || !teacherAssignForm.id_guru) return null;
  const owner = (props.classSubjectOwners || []).find(
    (o) =>
      Number(o.id_kelas) === Number(idKelas) &&
      Number(o.id_mapel) === Number(teacherAssignForm.id_mapel) &&
      Number(o.id_guru_mutlak) !== Number(teacherAssignForm.id_guru)
  );
  return owner ? owner.nama_guru : null;
};

const submitTeacherAssign = () => {
  teacherAssignForm.post('/admin/kurikulum-kelas/sync-teacher', {
    preserveScroll: true,
    onSuccess: () => { showTeacherAssignModal.value = false; },
  });
};

// ---- State Tampilan Per Kelas ----
const kelasId = ref(props.selectedKelasId || (props.classes?.[0]?.id_kelas ?? null));
const copySourceId = ref('');
const showModal = ref(false);
const showSubstituteModal = ref(false);
const selectedAllocationForSub = ref(null);

const form = useForm({
  id_kelas: kelasId.value,
  id_mapel: '',
  durasi_jp: 2,
  id_guru_mutlak: null,
});

const substituteForm = useForm({
  id_class_subject: '',
  id_guru_pengganti: '',
  materi_log: '',
});

const totalJp = computed(() => {
  return (props.allocations || []).reduce((acc, item) => acc + (item.durasi_jp || 0), 0);
});

const qualifiedTeachers = computed(() => {
  if (!form.id_mapel) return [];
  const subj = (props.subjects || []).find((s) => s.id_mapel === Number(form.id_mapel));
  return subj?.teachers || [];
});

const changeClass = () => {
  router.get('/admin/kurikulum-kelas', { id_kelas: kelasId.value }, { preserveState: false });
};

const openAddModal = () => {
  form.id_kelas = kelasId.value;
  form.id_mapel = '';
  form.durasi_jp = 2;
  form.id_guru_mutlak = null;
  showModal.value = true;
};

const openEditModal = (item) => {
  form.id_kelas = item.id_kelas;
  form.id_mapel = item.id_mapel;
  form.durasi_jp = item.durasi_jp;
  form.id_guru_mutlak = item.id_guru_mutlak ?? null;
  showModal.value = true;
};

const submitForm = () => {
  form.post('/admin/kurikulum-kelas', {
    preserveScroll: true,
    onSuccess: () => { showModal.value = false; },
  });
};

const deleteAllocation = (item) => {
  if (!confirm(`Hapus mapel "${item.subject?.nama_mapel}" dari kelas ini?`)) return;
  router.delete(`/admin/kurikulum-kelas/${item.id_class_subject}`, { preserveScroll: true });
};

const copyFromClass = () => {
  if (!copySourceId.value || !kelasId.value) return;
  router.post('/admin/kurikulum-kelas/copy', {
    source_kelas_id: copySourceId.value,
    target_kelas_id: kelasId.value,
  }, { preserveScroll: true });
};

const openSubstituteModal = (item) => {
  selectedAllocationForSub.value = {
    label: `${item.subject?.nama_mapel} (${item.durasi_jp} JP)`,
    guru_utama: item.guru_mutlak?.nama_guru,
  };
  substituteForm.id_class_subject = item.id_class_subject;
  substituteForm.id_guru_pengganti = '';
  substituteForm.materi_log = '';
  showSubstituteModal.value = true;
};

const openSubstituteFromGuruView = (guru, sub, cls) => {
  selectedAllocationForSub.value = {
    label: `${cls.nama_kelas} — ${sub.nama_mapel} (${cls.durasi_jp} JP)`,
    guru_utama: guru.nama_guru,
  };
  substituteForm.id_class_subject = cls.id_class_subject;
  substituteForm.id_guru_pengganti = '';
  substituteForm.materi_log = '';
  showSubstituteModal.value = true;
};

const submitSubstitute = () => {
  substituteForm.post('/admin/kbm/open-substitute', {
    preserveScroll: true,
    onSuccess: () => { showSubstituteModal.value = false; },
  });
};
</script>

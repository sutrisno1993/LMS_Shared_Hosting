<template>
  <Head title="Master Data Guru" />

  <AppLayout
    title="Master Data Guru"
    subtitle="Kelola data guru, akun login, dan pemetaan mata pelajaran yang diampu (Many-to-Many)"
  >
    <template #topbar-actions>
      <button
        @click="openImportModal"
        class="px-3.5 py-2 bg-slate-100 hover:bg-slate-100 border border-slate-200 text-slate-800 rounded-xl text-xs font-bold transition-all flex items-center gap-1.5"
      >
        <span>📥</span> Import Excel/CSV
      </button>
      <button
        @click="openCreateModal"
        class="px-4 py-2 bg-indigo-600 hover:bg-indigo-500 text-white rounded-xl text-xs font-bold transition-all shadow-lg shadow-indigo-500/20 flex items-center gap-1.5"
      >
        <span>➕</span> Tambah Guru
      </button>
    </template>

    <!-- Summary Cards -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
      <div class="rounded-2xl border border-slate-200 p-4" style="background: var(--card)">
        <div class="text-[11px] text-slate-600 font-semibold">Total Guru</div>
        <div class="text-2xl font-black text-slate-900 mt-1">{{ teachers.length }}</div>
      </div>
      <div class="rounded-2xl border border-slate-200 p-4" style="background: var(--card)">
        <div class="text-[11px] text-slate-600 font-semibold">Guru Aktif</div>
        <div class="text-2xl font-black text-emerald-400 mt-1">{{ teachers.filter(t => t.is_active).length }}</div>
      </div>
      <div class="rounded-2xl border border-slate-200 p-4" style="background: var(--card)">
        <div class="text-[11px] text-slate-600 font-semibold">Wali Kelas</div>
        <div class="text-2xl font-black text-indigo-400 mt-1">{{ teachers.filter(t => t.wali_kelas).length }}</div>
      </div>
      <div class="rounded-2xl border border-slate-200 p-4" style="background: var(--card)">
        <div class="text-[11px] text-slate-600 font-semibold">Terhubung WhatsApp</div>
        <div class="text-2xl font-black text-amber-400 mt-1">{{ teachers.filter(t => t.no_wa).length }}</div>
      </div>
    </div>

    <!-- Card Container -->
    <div class="rounded-2xl border border-slate-200 flex flex-col overflow-hidden" style="background: var(--card)">
      <!-- Toolbar -->
      <div class="p-5 border-b border-slate-200 flex flex-wrap items-center justify-between gap-4 bg-slate-100">
        <div class="font-bold text-sm">Daftar Guru ({{ filteredTeachers.length }} Orang)</div>

        <div class="flex flex-wrap items-center gap-3 w-full sm:w-auto">
          <select
            v-model="statusFilter"
            class="bg-black/20 border border-slate-200 rounded-xl px-3 py-2 text-xs text-slate-900 focus:outline-none focus:border-indigo-500"
          >
            <option value="ALL" class="bg-[#ffffff]">Semua Status</option>
            <option value="ACTIVE" class="bg-[#ffffff]">Aktif Saja</option>
            <option value="INACTIVE" class="bg-[#ffffff]">Nonaktif</option>
          </select>

          <div class="relative flex-1 sm:w-64">
            <input
              v-model="searchQuery"
              type="text"
              placeholder="🔍 Cari nama, kode, atau mapel..."
              class="w-full bg-black/20 border border-slate-200 rounded-xl px-4 py-2 text-xs text-slate-900 placeholder-slate-500 focus:outline-none focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500"
            />
          </div>
        </div>
      </div>

      <!-- Table -->
      <div class="overflow-x-auto">
        <table class="w-full text-left">
          <thead>
            <tr class="border-b border-slate-200 bg-black/20">
              <th class="px-5 py-3.5 text-[10px] font-semibold text-slate-500 uppercase tracking-wider">Guru & Kode</th>
              <th class="px-5 py-3.5 text-[10px] font-semibold text-slate-500 uppercase tracking-wider">Mapel Diampu (M2M)</th>
              <th class="px-5 py-3.5 text-[10px] font-semibold text-slate-500 uppercase tracking-wider">Shift & Kontak WA</th>
              <th class="px-5 py-3.5 text-[10px] font-semibold text-slate-500 uppercase tracking-wider">Status</th>
              <th class="px-5 py-3.5 text-[10px] font-semibold text-slate-500 uppercase tracking-wider text-right">Aksi</th>
            </tr>
          </thead>
          <tbody>
            <tr v-if="filteredTeachers.length === 0">
              <td colspan="5" class="px-5 py-12 text-center text-sm text-slate-500">
                Tidak ada data guru ditemukan.
              </td>
            </tr>
            <tr
              v-for="guru in filteredTeachers"
              :key="guru.id_guru"
              class="border-b border-slate-200 hover:bg-slate-100 transition-colors"
              :class="{ 'opacity-50': !guru.is_active }"
            >
              <td class="px-5 py-3.5">
                <div class="flex items-center gap-3">
                  <div class="w-9 h-9 rounded-xl bg-gradient-to-br from-indigo-500/20 to-violet-600/20 border border-indigo-500/30 flex items-center justify-center font-bold text-xs text-indigo-300 flex-shrink-0">
                    {{ getInitials(guru.nama_guru) }}
                  </div>
                  <div>
                    <div class="text-sm font-semibold text-slate-900">{{ guru.nama_guru }}</div>
                    <div class="flex items-center gap-2 mt-0.5">
                      <span class="px-1.5 py-0.5 bg-slate-100 rounded text-[10px] font-mono font-bold border border-slate-200 text-indigo-400">
                        Kode: {{ guru.kode_guru || '-' }}
                      </span>
                      <span v-if="guru.wali_kelas" class="px-1.5 py-0.5 bg-emerald-500/10 text-emerald-400 border border-emerald-500/20 rounded text-[10px] font-semibold">
                        Wali {{ guru.wali_kelas.nama_kelas }}
                      </span>
                    </div>
                  </div>
                </div>
              </td>

              <td class="px-5 py-3.5 max-w-xs">
                <div v-if="guru.subjects && guru.subjects.length > 0" class="flex flex-wrap gap-1">
                  <span
                    v-for="sub in guru.subjects"
                    :key="sub.id_mapel"
                    class="px-2 py-0.5 bg-indigo-500/10 text-indigo-300 border border-indigo-500/20 rounded-md text-[10px] font-semibold"
                  >
                    {{ sub.nama_mapel }}
                  </span>
                </div>
                <span v-else class="text-xs text-slate-500 italic">Belum ada mapel</span>
              </td>

              <td class="px-5 py-3.5">
                <div class="flex items-center gap-1.5 mb-1">
                  <span v-if="guru.shift_pagi" class="px-1.5 py-0.5 bg-sky-500/10 text-sky-400 border border-sky-500/20 rounded text-[10px] font-bold">PAGI</span>
                  <span v-if="guru.shift_siang" class="px-1.5 py-0.5 bg-amber-500/10 text-amber-400 border border-amber-500/20 rounded text-[10px] font-bold">SIANG</span>
                </div>
                <div v-if="guru.no_wa" class="text-xs text-slate-700 font-mono">🟢 {{ guru.no_wa }}</div>
                <div v-else class="text-[11px] text-slate-500 italic">No WA belum diatur</div>
              </td>

              <td class="px-5 py-3.5">
                <div class="flex flex-wrap items-center gap-1">
                  <span
                    class="px-2 py-0.5 rounded-full text-[10px] font-bold border"
                    :class="guru.is_active ? 'bg-emerald-500/10 text-emerald-400 border-emerald-500/20' : 'bg-rose-500/10 text-rose-400 border-rose-500/20'"
                  >
                    {{ guru.is_active ? 'Aktif' : 'Nonaktif' }}
                  </span>
                  <span v-if="guru.is_honorer" class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-500/15 text-amber-500 border border-amber-500/30">
                    Honorer
                  </span>
                  <span v-if="guru.is_struktural" class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-indigo-500/15 text-indigo-400 border border-indigo-500/30" :title="guru.jabatan_struktural || 'Struktural'">
                    Struktural Lv.{{ guru.struktural_level || 2 }}{{ guru.jabatan_struktural ? `: ${guru.jabatan_struktural}` : '' }}
                  </span>
                </div>
              </td>

              <td class="px-5 py-3.5 text-right">
                <div class="inline-flex items-center gap-1.5">
                  <a
                    v-if="guru.no_wa"
                    :href="formatWaLink(guru.no_wa)"
                    target="_blank"
                    class="px-2.5 py-1.5 bg-emerald-600/10 hover:bg-emerald-600 hover:text-slate-900 text-emerald-400 text-[11px] font-bold rounded-lg border border-emerald-500/20 transition-all"
                    title="Hubungi via WhatsApp"
                  >
                    💬 WA
                  </a>
                  <button
                    @click="openEditModal(guru)"
                    class="px-2.5 py-1.5 bg-indigo-500/10 hover:bg-indigo-500 hover:text-slate-900 text-indigo-400 text-[11px] font-bold rounded-lg border border-indigo-500/20 transition-all"
                  >
                    ✏️ Edit
                  </button>
                  <button
                    @click="deleteTeacher(guru)"
                    class="px-2.5 py-1.5 bg-rose-500/10 hover:bg-rose-500 hover:text-slate-900 text-rose-400 text-[11px] font-bold rounded-lg border border-rose-500/20 transition-all"
                  >
                    🗑️
                  </button>
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <!-- Footer -->
      <div class="p-4 border-t border-slate-200 flex items-center justify-between text-xs text-slate-600">
        <div>Menampilkan {{ filteredTeachers.length }} dari {{ teachers.length }} total guru</div>
      </div>
    </div>

    <!-- MODAL CREATE / EDIT GURU -->
    <div v-if="showModal" class="fixed inset-0 z-[100] bg-black/70 backdrop-blur-sm flex items-center justify-center p-4">
      <div class="bg-[#f1f5f9] border border-slate-200 rounded-2xl w-full max-w-2xl max-h-[90vh] flex flex-col shadow-2xl overflow-hidden">
        <div class="px-6 py-4 border-b border-slate-200 flex items-center justify-between bg-indigo-600/20">
          <h3 class="font-black text-base text-slate-900">
            {{ isEditing ? '✏️ Edit Data Guru' : '➕ Tambah Guru Baru' }}
          </h3>
          <button @click="closeModal" class="text-slate-600 hover:text-slate-900 text-xl font-bold">×</button>
        </div>

        <form @submit.prevent="submitForm" class="p-6 space-y-4 overflow-y-auto">
          <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
              <label class="block text-[11px] uppercase font-bold text-slate-600 mb-1.5">Nama Lengkap Guru *</label>
              <input
                v-model="form.nama_guru"
                type="text"
                required
                placeholder="Contoh: Budi Santoso, S.Kom"
                class="w-full bg-[#f8fafc] border border-slate-200 rounded-xl px-3.5 py-2.5 text-sm text-slate-900 focus:border-indigo-500 outline-none"
              />
            </div>
            <div>
              <label class="block text-[11px] uppercase font-bold text-slate-600 mb-1.5">Kode Guru (Opsional / Auto)</label>
              <input
                v-model.number="form.kode_guru"
                type="number"
                min="1"
                placeholder="Kosongkan untuk auto-generate"
                class="w-full bg-[#f8fafc] border border-slate-200 rounded-xl px-3.5 py-2.5 text-sm text-slate-900 focus:border-indigo-500 outline-none font-mono"
              />
            </div>
          </div>

          <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
              <label class="block text-[11px] uppercase font-bold text-slate-600 mb-1.5">Nomor WhatsApp (Untuk Login Guru)</label>
              <input
                v-model="form.no_wa"
                type="text"
                placeholder="081234567890"
                class="w-full bg-[#f8fafc] border border-slate-200 rounded-xl px-3.5 py-2.5 text-sm text-slate-900 focus:border-indigo-500 outline-none font-mono"
              />
            </div>
            <div>
              <label class="block text-[11px] uppercase font-bold text-slate-600 mb-1.5">
                {{ isEditing ? 'Reset Password Akun (Opsional)' : 'Password Awal Akun (Default: password123)' }}
              </label>
              <input
                v-model="form.password"
                type="text"
                placeholder="Kosongkan jika tidak diubah"
                class="w-full bg-[#f8fafc] border border-slate-200 rounded-xl px-3.5 py-2.5 text-sm text-slate-900 focus:border-indigo-500 outline-none"
              />
            </div>
          </div>

          <!-- Shift & Jam Mengajar -->
          <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 bg-black/20 p-3.5 rounded-xl border border-slate-200">
            <label class="flex items-center gap-2 text-xs text-slate-800 cursor-pointer">
              <input type="checkbox" v-model="form.shift_pagi" class="rounded bg-slate-800 border-slate-200 text-indigo-600" />
              <span>Shift Pagi</span>
            </label>
            <label class="flex items-center gap-2 text-xs text-slate-800 cursor-pointer">
              <input type="checkbox" v-model="form.shift_siang" class="rounded bg-slate-800 border-slate-200 text-indigo-600" />
              <span>Shift Siang</span>
            </label>
            <div>
              <label class="block text-[10px] text-slate-600 uppercase font-bold mb-1">Min JP</label>
              <input v-model.number="form.min_jp" type="number" min="0" class="w-full bg-[#f8fafc] border border-slate-200 rounded-lg px-2.5 py-1.5 text-xs text-slate-900" />
            </div>
            <div>
              <label class="block text-[10px] text-slate-600 uppercase font-bold mb-1">Max JP</label>
              <input v-model.number="form.max_jp" type="number" min="1" class="w-full bg-[#f8fafc] border border-slate-200 rounded-lg px-2.5 py-1.5 text-xs text-slate-900" />
            </div>
          </div>

          <!-- Hari Tersedia Pagi & Siang (Terpisah per Shift) -->
          <div class="space-y-3">
            <div v-if="form.shift_pagi">
              <label class="block text-[11px] uppercase font-bold text-slate-600 mb-2">☀️ Hari Tersedia Mengajar — Shift Pagi</label>
              <div class="flex flex-wrap gap-2">
                <label
                  v-for="day in daysList"
                  :key="'pagi-' + day"
                  class="px-3 py-1.5 rounded-lg border text-xs font-bold cursor-pointer transition-all"
                  :class="form.hari_tersedia_pagi.includes(day) ? 'bg-indigo-600/30 border-indigo-500 text-indigo-200' : 'bg-black/20 border-slate-200 text-slate-600'"
                >
                  <input type="checkbox" :value="day" v-model="form.hari_tersedia_pagi" class="hidden" />
                  {{ day }}
                </label>
              </div>
            </div>

            <div v-if="form.shift_siang">
              <label class="block text-[11px] uppercase font-bold text-slate-600 mb-2">🌤️ Hari Tersedia Mengajar — Shift Siang</label>
              <div class="flex flex-wrap gap-2">
                <label
                  v-for="day in daysList"
                  :key="'siang-' + day"
                  class="px-3 py-1.5 rounded-lg border text-xs font-bold cursor-pointer transition-all"
                  :class="form.hari_tersedia_siang.includes(day) ? 'bg-amber-600/30 border-amber-500 text-amber-200' : 'bg-black/20 border-slate-200 text-slate-600'"
                >
                  <input type="checkbox" :value="day" v-model="form.hari_tersedia_siang" class="hidden" />
                  {{ day }}
                </label>
              </div>
            </div>
          </div>

          <!-- Many-to-Many Mata Pelajaran -->
          <div>
            <div class="flex items-center justify-between mb-2">
              <label class="text-[11px] uppercase font-bold text-slate-600">
                Mata Pelajaran yang Diampu ({{ form.subject_ids.length }} dipilih)
              </label>
              <input
                v-model="subjectSearch"
                type="text"
                placeholder="Cari mapel..."
                class="bg-[#f8fafc] border border-slate-200 rounded-lg px-2.5 py-1 text-xs text-slate-900 w-44 outline-none focus:border-indigo-500"
              />
            </div>
            <div class="max-h-44 overflow-y-auto grid grid-cols-1 sm:grid-cols-2 gap-2 p-3 bg-black/20 rounded-xl border border-slate-200">
              <label
                v-for="mapel in filteredSubjectsForModal"
                :key="mapel.id_mapel"
                class="flex items-center gap-2 p-2 rounded-lg border text-xs cursor-pointer transition-colors"
                :class="form.subject_ids.includes(mapel.id_mapel) ? 'bg-indigo-600/20 border-indigo-500/50 text-white' : 'bg-slate-100 border-slate-200 text-slate-700 hover:bg-slate-100'"
              >
                <input type="checkbox" :value="mapel.id_mapel" v-model="form.subject_ids" class="rounded bg-slate-800 border-slate-200 text-indigo-600" />
                <div class="min-w-0">
                  <div class="font-semibold truncate">{{ mapel.nama_mapel }}</div>
                  <div class="text-[10px] text-slate-600">{{ mapel.kategori_mapel }} {{ mapel.tingkat ? `• ${mapel.tingkat}` : '' }}</div>
                </div>
              </label>
              <div v-if="filteredSubjectsForModal.length === 0" class="col-span-2 text-center text-xs text-slate-500 py-3">
                Belum ada mata pelajaran. Tambahkan dulu di menu Master Mapel.
              </div>
            </div>
          </div>

          <div class="rounded-xl border border-slate-200 bg-slate-100 p-3.5 space-y-2.5">
            <div class="text-[11px] uppercase font-bold text-slate-600">Status Kepegawaian &amp; Jabatan</div>
            <div class="flex flex-wrap gap-5">
              <label class="inline-flex items-center gap-2 cursor-pointer">
                <input type="checkbox" v-model="form.is_honorer" class="rounded border-slate-300 text-amber-600" />
                <span class="text-xs font-semibold text-slate-800">Guru Honorer</span>
              </label>
              <label class="inline-flex items-center gap-2 cursor-pointer">
                <input type="checkbox" v-model="form.is_struktural" class="rounded border-slate-300 text-indigo-600" />
                <span class="text-xs font-semibold text-slate-800">Guru Struktural</span>
              </label>
            </div>
            <div v-if="form.is_struktural" class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
              <select
                v-model.number="form.struktural_level"
                class="w-full bg-[#f8fafc] border border-slate-200 rounded-lg px-3 py-2 text-xs font-semibold text-slate-900 outline-none focus:border-indigo-500"
              >
                <option :value="1">Level 1 — Pimpinan (Tidak ikut kuesioner)</option>
                <option :value="2">Level 2 — Waka / Kaprog (Ikut kuesioner)</option>
              </select>
              <input
                v-model="form.jabatan_struktural"
                type="text"
                placeholder="Nama Jabatan Struktural (misal: Waka Kurikulum)..."
                class="w-full bg-[#f8fafc] border border-slate-200 rounded-lg px-3 py-2 text-xs text-slate-900 outline-none focus:border-indigo-500"
              />
            </div>
          </div>

          <div v-if="isEditing" class="flex items-center gap-2 pt-1">
            <input type="checkbox" id="guru_is_active" v-model="form.is_active" class="rounded bg-slate-800 border-slate-200 text-indigo-600" />
            <label for="guru_is_active" class="text-xs font-semibold text-slate-700 cursor-pointer">Status Guru Aktif</label>
          </div>

          <div class="pt-4 border-t border-slate-200 flex justify-end gap-2">
            <button type="button" @click="closeModal" class="px-4 py-2 bg-slate-100 hover:bg-slate-100 rounded-xl text-xs font-bold text-slate-700">
              Batal
            </button>
            <button type="submit" :disabled="form.processing" class="px-5 py-2 bg-indigo-600 hover:bg-indigo-500 rounded-xl text-xs font-bold text-white shadow-lg shadow-indigo-500/20 disabled:opacity-50">
              {{ form.processing ? 'Menyimpan...' : (isEditing ? 'Simpan Perubahan' : 'Simpan Guru') }}
            </button>
          </div>
        </form>
      </div>
    </div>

    <!-- MODAL IMPORT EXCEL / CSV GURU -->
    <div v-if="showImportModal" class="fixed inset-0 z-[100] bg-black/70 backdrop-blur-sm flex items-center justify-center p-4">
      <div class="bg-[#f1f5f9] border border-slate-200 rounded-2xl w-full max-w-lg p-6 shadow-2xl space-y-4">
        <div class="flex items-center justify-between border-b border-slate-200 pb-3">
          <h3 class="font-black text-base text-slate-900">📥 Import Massal Data Guru (.xlsx / .csv)</h3>
          <button @click="showImportModal = false" class="text-slate-600 hover:text-slate-900 text-xl font-bold">×</button>
        </div>

        <div class="text-xs text-slate-700 bg-indigo-500/10 border border-indigo-500/20 rounded-xl p-3.5 space-y-1.5">
          <p class="font-bold text-indigo-300">Format Kolom (Baris 1 = Header):</p>
          <p><code class="text-indigo-200">kode_guru (opsional), nama_guru (wajib), no_wa (opsional)</code></p>
        </div>

        <input
          type="file"
          accept=".xlsx,.xls,.csv"
          @change="handleImportFile"
          class="w-full text-xs text-slate-700 file:mr-4 file:py-2 file:px-4 file:rounded-xl file:border-0 file:text-xs file:font-bold file:bg-indigo-600 file:text-white hover:file:bg-indigo-500"
        />

        <div v-if="importPreview.length > 0" class="max-h-48 overflow-y-auto rounded-xl border border-slate-200 bg-black/20 p-3 text-xs space-y-1">
          <div class="font-bold text-emerald-400 mb-2">Siap diimpor: {{ importPreview.length }} guru</div>
          <div v-for="(item, idx) in importPreview.slice(0, 10)" :key="idx" class="flex justify-between text-slate-700 border-b border-slate-200 py-1">
            <span>{{ item.nama_guru }}</span>
            <span class="font-mono text-slate-600">{{ item.kode_guru || 'Auto' }} | {{ item.no_wa || '-' }}</span>
          </div>
          <div v-if="importPreview.length > 10" class="text-[10px] text-slate-500 pt-1">
            ...dan {{ importPreview.length - 10 }} data lainnya.
          </div>
        </div>

        <div class="flex justify-end gap-2 pt-2">
          <button @click="showImportModal = false" class="px-4 py-2 bg-slate-100 hover:bg-slate-100 rounded-xl text-xs font-bold text-slate-700">Batal</button>
          <button
            @click="submitImport"
            :disabled="importPreview.length === 0 || isImporting"
            class="px-5 py-2 bg-emerald-600 hover:bg-emerald-500 rounded-xl text-xs font-bold text-white disabled:opacity-50"
          >
            {{ isImporting ? 'Mengimpor...' : 'Jalankan Import' }}
          </button>
        </div>
      </div>
    </div>
  </AppLayout>
</template>

<script setup>
import { ref, computed } from 'vue';
import { Head, useForm, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import * as XLSX from 'xlsx';

const props = defineProps({
  teachers: Array,
  subjects: Array,
  daysList: Array,
});

const searchQuery = ref('');
const statusFilter = ref('ALL');
const subjectSearch = ref('');

const showModal = ref(false);
const isEditing = ref(false);
const editingId = ref(null);

const showImportModal = ref(false);
const importPreview = ref([]);
const isImporting = ref(false);

const form = useForm({
  nama_guru: '',
  kode_guru: null,
  no_wa: '',
  password: '',
  shift_pagi: true,
  shift_siang: true,
  hari_tersedia: ['SENIN', 'SELASA', 'RABU', 'KAMIS', 'JUMAT'],
  hari_tersedia_pagi: ['SENIN', 'SELASA', 'RABU', 'KAMIS', 'JUMAT'],
  hari_tersedia_siang: ['SENIN', 'SELASA', 'RABU', 'KAMIS', 'JUMAT'],
  min_jp: 2,
  max_jp: 60,
  subject_ids: [],
  is_active: true,
  is_honorer: false,
  is_struktural: false,
  struktural_level: 2,
  jabatan_struktural: '',
});

const filteredTeachers = computed(() => {
  return (props.teachers || []).filter((guru) => {
    if (statusFilter.value === 'ACTIVE' && !guru.is_active) return false;
    if (statusFilter.value === 'INACTIVE' && guru.is_active) return false;

    if (!searchQuery.value) return true;
    const q = searchQuery.value.toLowerCase();
    const matchName = guru.nama_guru?.toLowerCase().includes(q);
    const matchCode = guru.kode_guru && String(guru.kode_guru).toLowerCase().includes(q);
    const matchSubject = (guru.subjects || []).some((s) => s.nama_mapel.toLowerCase().includes(q));
    return matchName || matchCode || matchSubject;
  });
});

const filteredSubjectsForModal = computed(() => {
  const list = props.subjects || [];
  if (!subjectSearch.value) return list;
  const q = subjectSearch.value.toLowerCase();
  return list.filter((s) => s.nama_mapel.toLowerCase().includes(q));
});

const openCreateModal = () => {
  isEditing.value = false;
  editingId.value = null;
  form.reset();
  form.hari_tersedia = ['SENIN', 'SELASA', 'RABU', 'KAMIS', 'JUMAT'];
  form.hari_tersedia_pagi = ['SENIN', 'SELASA', 'RABU', 'KAMIS', 'JUMAT'];
  form.hari_tersedia_siang = ['SENIN', 'SELASA', 'RABU', 'KAMIS', 'JUMAT'];
  form.shift_pagi = true;
  form.shift_siang = true;
  form.min_jp = 2;
  form.max_jp = 60;
  form.subject_ids = [];
  form.is_active = true;
  form.is_honorer = false;
  form.is_struktural = false;
  form.struktural_level = 2;
  form.jabatan_struktural = '';
  subjectSearch.value = '';
  showModal.value = true;
};

const openEditModal = (guru) => {
  isEditing.value = true;
  editingId.value = guru.id_guru;
  form.nama_guru = guru.nama_guru;
  form.kode_guru = guru.kode_guru;
  form.no_wa = guru.no_wa || '';
  form.password = '';
  form.shift_pagi = !!guru.shift_pagi;
  form.shift_siang = !!guru.shift_siang;
  const baseDays = Array.isArray(guru.hari_tersedia) && guru.hari_tersedia.length
    ? [...guru.hari_tersedia]
    : ['SENIN', 'SELASA', 'RABU', 'KAMIS', 'JUMAT'];
  form.hari_tersedia = baseDays;
  form.hari_tersedia_pagi = Array.isArray(guru.hari_tersedia_pagi) && guru.hari_tersedia_pagi.length
    ? [...guru.hari_tersedia_pagi]
    : [...baseDays];
  form.hari_tersedia_siang = Array.isArray(guru.hari_tersedia_siang) && guru.hari_tersedia_siang.length
    ? [...guru.hari_tersedia_siang]
    : [...baseDays];
  form.min_jp = guru.min_jp ?? 2;
  form.max_jp = guru.max_jp ?? 60;
  form.subject_ids = (guru.subjects || []).map((s) => s.id_mapel);
  form.is_active = !!guru.is_active;
  form.is_honorer = !!guru.is_honorer;
  form.is_struktural = !!guru.is_struktural;
  form.struktural_level = guru.struktural_level || 2;
  form.jabatan_struktural = guru.jabatan_struktural || '';
  subjectSearch.value = '';
  showModal.value = true;
};

const closeModal = () => {
  showModal.value = false;
};

const submitForm = () => {
  if (isEditing.value) {
    form.put(`/admin/guru/${editingId.value}`, {
      preserveScroll: true,
      onSuccess: () => { showModal.value = false; },
    });
  } else {
    form.post('/admin/guru', {
      preserveScroll: true,
      onSuccess: () => { showModal.value = false; },
    });
  }
};

const deleteTeacher = (guru) => {
  if (!confirm(`Hapus / nonaktifkan guru "${guru.nama_guru}"?`)) return;
  router.delete(`/admin/guru/${guru.id_guru}`, { preserveScroll: true });
};

const openImportModal = () => {
  importPreview.value = [];
  showImportModal.value = true;
};

const handleImportFile = (e) => {
  const file = e.target.files[0];
  if (!file) return;
  const reader = new FileReader();
  reader.onload = (evt) => {
    const wb = XLSX.read(evt.target.result, { type: 'binary' });
    const ws = wb.Sheets[wb.SheetNames[0]];
    const rows = XLSX.utils.sheet_to_json(ws, { header: 1 });
    const parsed = [];
    for (let i = 1; i < rows.length; i++) {
      const r = rows[i];
      if (!r || (!r[0] && !r[1])) continue;
      // Support 2 or 3 columns: [kode_guru, nama_guru, no_wa] or if col 0 is non-numeric treat as nama_guru
      const firstIsNumeric = r[0] !== undefined && r[0] !== '' && !isNaN(Number(r[0]));
      if (firstIsNumeric) {
        if (!r[1]) continue;
        parsed.push({
          kode_guru: Number(r[0]),
          nama_guru: String(r[1]).trim(),
          no_wa: r[2] ? String(r[2]).trim() : '',
        });
      } else {
        parsed.push({
          kode_guru: null,
          nama_guru: String(r[0]).trim(),
          no_wa: r[1] ? String(r[1]).trim() : '',
        });
      }
    }
    importPreview.value = parsed;
  };
  reader.readAsBinaryString(file);
};

const submitImport = () => {
  isImporting.value = true;
  router.post('/admin/guru/import', { teachers: importPreview.value }, {
    preserveScroll: true,
    onFinish: () => { isImporting.value = false; },
    onSuccess: () => { showImportModal.value = false; },
  });
};

const getInitials = (name) => {
  if (!name) return 'G';
  return name.split(' ').map((w) => w[0]).slice(0, 2).join('').toUpperCase();
};

const formatWaLink = (noWa) => {
  if (!noWa) return '#';
  let clean = String(noWa).replace(/[^0-9]/g, '');
  if (clean.startsWith('0')) clean = '62' + clean.slice(1);
  return `https://wa.me/${clean}`;
};
</script>

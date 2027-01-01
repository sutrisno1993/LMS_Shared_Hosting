<template>
  <Head title="Master Data Kelas & Rombel" />

  <AppLayout
    title="Master Kelas & Rombel"
    subtitle="Tambah dan kelola rombongan belajar, tingkat, jurusan, shift, dan wali kelas secara mandiri"
  >
    <template #topbar-actions>
      <div class="flex items-center gap-2">
        <button
          @click="openPromoteModal"
          class="px-4 py-2 bg-emerald-600 hover:bg-emerald-500 text-white rounded-xl text-xs font-bold transition-all shadow-lg shadow-emerald-500/20 flex items-center gap-1.5"
        >
          <span>🎓</span> Kenaikan Kelas / Lulus
        </button>
        <button
          @click="openCreateModal"
          class="px-4 py-2 bg-indigo-600 hover:bg-indigo-500 text-white rounded-xl text-xs font-bold transition-all shadow-lg shadow-indigo-500/20 flex items-center gap-1.5"
        >
          <span>➕</span> Tambah Kelas
        </button>
      </div>
    </template>

    <!-- Summary Cards -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
      <div class="rounded-2xl border border-slate-200 p-4" style="background: var(--card)">
        <div class="text-[11px] text-slate-600 font-semibold">Total Kelas</div>
        <div class="text-2xl font-black text-slate-900 mt-1">{{ classes.length }}</div>
      </div>
      <div class="rounded-2xl border border-slate-200 p-4" style="background: var(--card)">
        <div class="text-[11px] text-slate-600 font-semibold">Shift Pagi</div>
        <div class="text-2xl font-black text-sky-400 mt-1">{{ classes.filter(c => c.shift_operasional === 'PAGI').length }}</div>
      </div>
      <div class="rounded-2xl border border-slate-200 p-4" style="background: var(--card)">
        <div class="text-[11px] text-slate-600 font-semibold">Shift Siang</div>
        <div class="text-2xl font-black text-amber-400 mt-1">{{ classes.filter(c => c.shift_operasional === 'SIANG').length }}</div>
      </div>
      <div class="rounded-2xl border border-slate-200 p-4" style="background: var(--card)">
        <div class="text-[11px] text-slate-600 font-semibold">Total Siswa Terdaftar</div>
        <div class="text-2xl font-black text-emerald-400 mt-1">{{ totalStudents }}</div>
      </div>
    </div>

    <!-- Table Card -->
    <div class="rounded-2xl border border-slate-200 overflow-hidden" style="background: var(--card)">
      <div class="p-5 border-b border-slate-200 flex flex-wrap items-center justify-between gap-4 bg-slate-100">
        <div class="font-bold text-sm">Daftar Kelas ({{ filteredClasses.length }})</div>
        <div class="flex flex-wrap items-center gap-3">
          <select
            v-model="filterTingkat"
            class="bg-black/20 border border-slate-200 rounded-xl px-3 py-2 text-xs text-slate-900 outline-none focus:border-indigo-500"
          >
            <option value="" class="bg-[#ffffff]">Semua Tingkat</option>
            <option v-for="t in tingkatList" :key="t" :value="t" class="bg-[#ffffff]">Tingkat {{ t }}</option>
          </select>
          <select
            v-model="filterShift"
            class="bg-black/20 border border-slate-200 rounded-xl px-3 py-2 text-xs text-slate-900 outline-none focus:border-indigo-500"
          >
            <option value="" class="bg-[#ffffff]">Semua Shift</option>
            <option value="PAGI" class="bg-[#ffffff]">PAGI</option>
            <option value="SIANG" class="bg-[#ffffff]">SIANG</option>
          </select>
          <input
            v-model="searchQuery"
            type="text"
            placeholder="🔍 Cari nama kelas / jurusan..."
            class="bg-black/20 border border-slate-200 rounded-xl px-4 py-2 text-xs text-slate-900 placeholder-slate-500 outline-none focus:border-indigo-500 w-56"
          />
        </div>
      </div>

      <div class="overflow-x-auto">
        <table class="w-full text-left">
          <thead>
            <tr class="border-b border-slate-200 bg-black/20">
              <th class="px-5 py-3.5 text-[10px] font-semibold text-slate-500 uppercase tracking-wider">Nama Kelas</th>
              <th class="px-5 py-3.5 text-[10px] font-semibold text-slate-500 uppercase tracking-wider">Tingkat / Jurusan</th>
              <th class="px-5 py-3.5 text-[10px] font-semibold text-slate-500 uppercase tracking-wider">Shift</th>
              <th class="px-5 py-3.5 text-[10px] font-semibold text-slate-500 uppercase tracking-wider">Wali Kelas</th>
              <th class="px-5 py-3.5 text-[10px] font-semibold text-slate-500 uppercase tracking-wider">Siswa & Mapel</th>
              <th class="px-5 py-3.5 text-[10px] font-semibold text-slate-500 uppercase tracking-wider">Status</th>
              <th class="px-5 py-3.5 text-[10px] font-semibold text-slate-500 uppercase tracking-wider text-right">Aksi</th>
            </tr>
          </thead>
          <tbody>
            <tr v-if="filteredClasses.length === 0">
              <td colspan="7" class="px-5 py-12 text-center text-sm text-slate-500">
                Belum ada data kelas sesuai filter.
              </td>
            </tr>
            <tr
              v-for="cls in filteredClasses"
              :key="cls.id_kelas"
              class="border-b border-slate-200 hover:bg-slate-100 transition-colors"
              :class="{ 'opacity-50': !cls.is_active }"
            >
              <td class="px-5 py-3.5">
                <div class="font-bold text-sm text-slate-900">{{ cls.nama_kelas }}</div>
              </td>
              <td class="px-5 py-3.5 text-xs text-slate-700">
                <span class="font-bold text-indigo-300">{{ cls.tingkat || '-' }}</span>
                <span class="mx-1 text-slate-600">/</span>
                <span>{{ cls.jurusan || '-' }}</span>
              </td>
              <td class="px-5 py-3.5">
                <span
                  class="px-2.5 py-1 rounded-lg text-[10px] font-bold border"
                  :class="cls.shift_operasional === 'PAGI' ? 'bg-sky-500/10 text-sky-400 border-sky-500/20' : 'bg-amber-500/10 text-amber-400 border-amber-500/20'"
                >
                  {{ cls.shift_operasional }}
                </span>
              </td>
              <td class="px-5 py-3.5 text-xs">
                <span v-if="cls.wali_kelas" class="text-emerald-400 font-semibold">{{ cls.wali_kelas.nama_guru }}</span>
                <span v-else class="text-slate-500 italic">Belum diatur</span>
              </td>
              <td class="px-5 py-3.5 text-xs text-slate-700">
                <div>👥 {{ cls.students_count ?? 0 }} Siswa</div>
                <div class="text-[11px] text-slate-600">📚 {{ cls.class_subjects_count ?? 0 }} Mapel</div>
              </td>
              <td class="px-5 py-3.5">
                <span
                  class="px-2 py-0.5 rounded-full text-[10px] font-bold border"
                  :class="cls.is_active ? 'bg-emerald-500/10 text-emerald-400 border-emerald-500/20' : 'bg-rose-500/10 text-rose-400 border-rose-500/20'"
                >
                  {{ cls.is_active ? 'Aktif' : 'Nonaktif' }}
                </span>
              </td>
              <td class="px-5 py-3.5 text-right">
                <div class="inline-flex items-center gap-1.5">
                  <Link
                    :href="`/admin/kurikulum-kelas?id_kelas=${cls.id_kelas}`"
                    class="px-2.5 py-1.5 bg-emerald-500/10 hover:bg-emerald-500 hover:text-slate-900 text-emerald-400 text-[11px] font-bold rounded-lg border border-emerald-500/20 transition-all"
                  >
                    🧩 Mapel
                  </Link>
                  <button
                    @click="openEditModal(cls)"
                    class="px-2.5 py-1.5 bg-indigo-500/10 hover:bg-indigo-500 hover:text-slate-900 text-indigo-400 text-[11px] font-bold rounded-lg border border-indigo-500/20 transition-all"
                  >
                    ✏️ Edit
                  </button>
                  <button
                    @click="deleteKelas(cls)"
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
    </div>

    <!-- MODAL CREATE / EDIT KELAS -->
    <div v-if="showModal" class="fixed inset-0 z-[100] bg-black/70 backdrop-blur-sm flex items-center justify-center p-4">
      <div class="bg-[#f1f5f9] border border-slate-200 rounded-2xl w-full max-w-lg overflow-hidden shadow-2xl">
        <div class="px-6 py-4 border-b border-slate-200 bg-indigo-600/20 flex items-center justify-between">
          <h3 class="font-black text-base text-slate-900">
            {{ isEditing ? '✏️ Edit Kelas' : '➕ Tambah Kelas Baru' }}
          </h3>
          <button @click="showModal = false" class="text-slate-600 hover:text-slate-900 text-xl font-bold">×</button>
        </div>

        <form @submit.prevent="submitForm" class="p-6 space-y-4">
          <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
              <label class="block text-[11px] uppercase font-bold text-slate-600 mb-1.5">Nama Kelas (Operasional) *</label>
              <input
                v-model="form.nama_kelas"
                type="text"
                required
                placeholder="Contoh: X TJKT 1"
                class="w-full bg-[#f8fafc] border border-slate-200 rounded-xl px-3.5 py-2.5 text-sm text-slate-900 focus:border-indigo-500 outline-none"
              />
            </div>
            <div>
              <label class="block text-[11px] uppercase font-bold text-slate-600 mb-1.5">Nama Resmi Rapor (Opsional)</label>
              <input
                v-model="form.nama_resmi_rapor"
                type="text"
                placeholder="Contoh: X Teknik Komputer dan Jaringan 1"
                class="w-full bg-[#f8fafc] border border-slate-200 rounded-xl px-3.5 py-2.5 text-sm text-slate-900 focus:border-indigo-500 outline-none"
              />
            </div>
          </div>

          <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
              <label class="block text-[11px] uppercase font-bold text-slate-600 mb-1.5">Tingkat</label>
              <input
                v-model="form.tingkat"
                list="tingkat-options"
                placeholder="Contoh: X / 10 / VII"
                class="w-full bg-[#f8fafc] border border-slate-200 rounded-xl px-3.5 py-2.5 text-sm text-slate-900 focus:border-indigo-500 outline-none"
              />
              <datalist id="tingkat-options">
                <option v-for="t in tingkatOptions" :key="t" :value="t" />
              </datalist>
            </div>
            <div>
              <label class="block text-[11px] uppercase font-bold text-slate-600 mb-1.5">Jurusan / Peminatan</label>
              <input
                v-model="form.jurusan"
                list="jurusan-options"
                placeholder="Contoh: TJKT / IPA / UMUM"
                class="w-full bg-[#f8fafc] border border-slate-200 rounded-xl px-3.5 py-2.5 text-sm text-slate-900 focus:border-indigo-500 outline-none"
              />
              <datalist id="jurusan-options">
                <option v-for="j in jurusanOptions" :key="j" :value="j" />
              </datalist>
            </div>
          </div>

          <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
              <label class="block text-[11px] uppercase font-bold text-slate-600 mb-1.5">Shift Operasional *</label>
              <select
                v-model="form.shift_operasional"
                required
                class="w-full bg-[#f8fafc] border border-slate-200 rounded-xl px-3.5 py-2.5 text-sm text-slate-900 focus:border-indigo-500 outline-none"
              >
                <option value="PAGI">PAGI</option>
                <option value="SIANG">SIANG</option>
              </select>
            </div>
            <div>
              <label class="block text-[11px] uppercase font-bold text-slate-600 mb-1.5">Wali Kelas (Opsional)</label>
              <select
                v-model="form.id_guru_wali"
                class="w-full bg-[#f8fafc] border border-slate-200 rounded-xl px-3.5 py-2.5 text-sm text-slate-900 focus:border-indigo-500 outline-none"
              >
                <option :value="null">-- Belum Ditugaskan --</option>
                <option
                  v-for="t in teachers"
                  :key="t.id_guru"
                  :value="t.id_guru"
                  :disabled="isTeacherWaliElsewhere(t.id_guru)"
                >
                  {{ t.nama_guru }} {{ isTeacherWaliElsewhere(t.id_guru) ? '(Wali Kelas Lain)' : '' }}
                </option>
              </select>
            </div>
          </div>

          <div v-if="isEditing" class="flex items-center gap-2 pt-1">
            <input type="checkbox" id="kelas_active" v-model="form.is_active" class="rounded bg-slate-800 border-slate-200 text-indigo-600" />
            <label for="kelas_active" class="text-xs font-semibold text-slate-700 cursor-pointer">Kelas Aktif</label>
          </div>

          <div class="pt-4 border-t border-slate-200 flex justify-end gap-2">
            <button type="button" @click="showModal = false" class="px-4 py-2 bg-slate-100 hover:bg-slate-100 rounded-xl text-xs font-bold text-slate-700">
              Batal
            </button>
            <button type="submit" :disabled="form.processing" class="px-5 py-2 bg-indigo-600 hover:bg-indigo-500 rounded-xl text-xs font-bold text-white disabled:opacity-50">
              {{ form.processing ? 'Menyimpan...' : (isEditing ? 'Simpan Perubahan' : 'Simpan Kelas') }}
            </button>
          </div>
        </form>
      </div>
    </div>

    <!-- Modal Kenaikan Kelas & Kelulusan Massal -->
    <div v-if="showPromoteModal" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/70 backdrop-blur-sm">
      <div class="w-full max-w-lg rounded-2xl border border-slate-200 shadow-2xl overflow-hidden bg-white">
        <div class="px-6 py-4 border-b border-slate-200 flex items-center justify-between bg-slate-100">
          <h3 class="font-bold text-sm text-slate-900">🎓 Kenaikan Kelas & Kelulusan Massal</h3>
          <button @click="showPromoteModal = false" class="text-slate-600 hover:text-slate-900">✕</button>
        </div>

        <form @submit.prevent="submitPromote" class="p-6 space-y-4">
          <div>
            <label class="block text-[11px] uppercase font-bold text-slate-600 mb-1.5">Aksi Massal *</label>
            <select v-model="promoteForm.action" class="w-full bg-[#f8fafc] border border-slate-200 rounded-xl px-3.5 py-2.5 text-sm text-slate-900 outline-none">
              <option value="PROMOTE">Naik / Pindah Kelas Massal</option>
              <option value="GRADUATE">Luluskan Semua Siswa Aktif di Kelas</option>
            </select>
          </div>

          <div>
            <label class="block text-[11px] uppercase font-bold text-slate-600 mb-1.5">Kelas Asal *</label>
            <select v-model="promoteForm.source_class_id" required class="w-full bg-[#f8fafc] border border-slate-200 rounded-xl px-3.5 py-2.5 text-sm text-slate-900 outline-none">
              <option value="" disabled>-- Pilih Kelas Asal --</option>
              <option v-for="c in classes" :key="c.id_kelas" :value="c.id_kelas">
                {{ c.nama_kelas }} ({{ c.students_count || 0 }} siswa)
              </option>
            </select>
            <p v-if="promoteForm.errors.source_class_id" class="text-rose-500 text-xs mt-1">{{ promoteForm.errors.source_class_id }}</p>
          </div>

          <div v-if="promoteForm.action === 'PROMOTE'">
            <label class="block text-[11px] uppercase font-bold text-slate-600 mb-1.5">Kelas Tujuan *</label>
            <select v-model="promoteForm.target_class_id" required class="w-full bg-[#f8fafc] border border-slate-200 rounded-xl px-3.5 py-2.5 text-sm text-slate-900 outline-none">
              <option value="" disabled>-- Pilih Kelas Tujuan --</option>
              <option v-for="c in classes" :key="c.id_kelas" :value="c.id_kelas" :disabled="c.id_kelas === promoteForm.source_class_id">
                {{ c.nama_kelas }}
              </option>
            </select>
            <p v-if="promoteForm.errors.target_class_id" class="text-rose-500 text-xs mt-1">{{ promoteForm.errors.target_class_id }}</p>
          </div>

          <div v-else>
            <label class="block text-[11px] uppercase font-bold text-slate-600 mb-1.5">Tanggal Lulus</label>
            <input v-model="promoteForm.tanggal_lulus" type="date" class="w-full bg-[#f8fafc] border border-slate-200 rounded-xl px-3.5 py-2.5 text-sm text-slate-900 outline-none" />
          </div>

          <div>
            <label class="block text-[11px] uppercase font-bold text-slate-600 mb-1.5">Update Tahun Ajaran Aktif (Opsional)</label>
            <input v-model="promoteForm.academic_year" type="text" placeholder="Contoh: 2027/2028" class="w-full bg-[#f8fafc] border border-slate-200 rounded-xl px-3.5 py-2.5 text-sm text-slate-900 outline-none" />
          </div>

          <div class="pt-4 border-t border-slate-200 flex justify-end gap-2">
            <button type="button" @click="showPromoteModal = false" class="px-4 py-2 bg-slate-100 hover:bg-slate-200 rounded-xl text-xs font-bold text-slate-700">
              Batal
            </button>
            <button type="submit" :disabled="promoteForm.processing" class="px-5 py-2 bg-emerald-600 hover:bg-emerald-500 rounded-xl text-xs font-bold text-white disabled:opacity-50">
              {{ promoteForm.processing ? 'Memproses...' : 'Eksekusi Sekarang' }}
            </button>
          </div>
        </form>
      </div>
    </div>
  </AppLayout>
</template>

<script setup>
import { ref, computed } from 'vue';
import { Head, Link, useForm, usePage, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';

const props = defineProps({
  classes: Array,
  teachers: Array,
});

const page = usePage();

const searchQuery = ref('');
const filterTingkat = ref('');
const filterShift = ref('');

const showModal = ref(false);
const isEditing = ref(false);
const editingId = ref(null);

const form = useForm({
  nama_kelas: '',
  nama_resmi_rapor: '',
  tingkat: '',
  jurusan: '',
  shift_operasional: 'PAGI',
  id_guru_wali: null,
  is_active: true,
});

const tingkatOptions = computed(() => page.props.app?.settings?.tingkat_options || ['X', 'XI', 'XII']);
const jurusanOptions = computed(() => page.props.app?.settings?.jurusan_options || ['UMUM']);

const tingkatList = computed(() => {
  const set = new Set((props.classes || []).map((c) => c.tingkat).filter(Boolean));
  return Array.from(set).sort();
});

const totalStudents = computed(() => {
  return (props.classes || []).reduce((acc, c) => acc + (c.students_count || 0), 0);
});

const filteredClasses = computed(() => {
  return (props.classes || []).filter((c) => {
    if (filterTingkat.value && c.tingkat !== filterTingkat.value) return false;
    if (filterShift.value && c.shift_operasional !== filterShift.value) return false;
    if (!searchQuery.value) return true;
    const q = searchQuery.value.toLowerCase();
    return (
      c.nama_kelas?.toLowerCase().includes(q) ||
      c.jurusan?.toLowerCase().includes(q) ||
      c.tingkat?.toLowerCase().includes(q)
    );
  });
});

const isTeacherWaliElsewhere = (teacherId) => {
  return (props.classes || []).some(
    (c) => c.id_guru_wali === teacherId && c.id_kelas !== editingId.value
  );
};

const openCreateModal = () => {
  isEditing.value = false;
  editingId.value = null;
  form.reset();
  form.shift_operasional = 'PAGI';
  form.id_guru_wali = null;
  form.is_active = true;
  showModal.value = true;
};

const openEditModal = (cls) => {
  isEditing.value = true;
  editingId.value = cls.id_kelas;
  form.nama_kelas = cls.nama_kelas;
  form.nama_resmi_rapor = cls.nama_resmi_rapor || '';
  form.tingkat = cls.tingkat || '';
  form.jurusan = cls.jurusan || '';
  form.shift_operasional = cls.shift_operasional || 'PAGI';
  form.id_guru_wali = cls.id_guru_wali ?? null;
  form.is_active = !!cls.is_active;
  showModal.value = true;
};

const submitForm = () => {
  if (isEditing.value) {
    form.put(`/admin/kelas/${editingId.value}`, {
      preserveScroll: true,
      onSuccess: () => { showModal.value = false; },
    });
  } else {
    form.post('/admin/kelas', {
      preserveScroll: true,
      onSuccess: () => { showModal.value = false; },
    });
  }
};

const deleteKelas = (cls) => {
  if (!confirm(`Hapus / nonaktifkan kelas "${cls.nama_kelas}"?`)) return;
  router.delete(`/admin/kelas/${cls.id_kelas}`, { preserveScroll: true });
};

const showPromoteModal = ref(false);
const promoteForm = useForm({
  action: 'PROMOTE',
  source_class_id: '',
  target_class_id: '',
  tanggal_lulus: new Date().toISOString().slice(0, 10),
  academic_year: '',
});

const openPromoteModal = () => {
  promoteForm.reset();
  promoteForm.action = 'PROMOTE';
  promoteForm.tanggal_lulus = new Date().toISOString().slice(0, 10);
  showPromoteModal.value = true;
};

const submitPromote = () => {
  promoteForm.post('/admin/kelas/promote', {
    preserveScroll: true,
    onSuccess: () => { showPromoteModal.value = false; },
  });
};
</script>

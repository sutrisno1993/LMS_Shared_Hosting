<template>
  <Head title="Master Mata Pelajaran & KKM" />

  <AppLayout
    title="Master Mata Pelajaran & KKM"
    subtitle="Kelola daftar mata pelajaran, KKM, kategori kurikulum, serta guru pengampu (Many-to-Many)"
  >
    <template #topbar-actions>
      <button
        @click="openCreateModal"
        class="px-4 py-2 bg-indigo-600 hover:bg-indigo-500 text-white rounded-xl text-xs font-bold transition-all shadow-lg shadow-indigo-500/20 flex items-center gap-1.5"
      >
        <span>➕</span> Tambah Mata Pelajaran
      </button>
    </template>

    <!-- Summary Cards -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
      <div class="rounded-2xl border border-slate-200 p-4" style="background: var(--card)">
        <div class="text-[11px] text-slate-600 font-semibold">Total Mapel</div>
        <div class="text-2xl font-black text-slate-900 mt-1">{{ subjects.length }}</div>
      </div>
      <div class="rounded-2xl border border-slate-200 p-4" style="background: var(--card)">
        <div class="text-[11px] text-slate-600 font-semibold">Mapel Aktif</div>
        <div class="text-2xl font-black text-emerald-400 mt-1">{{ subjects.filter(s => s.is_active).length }}</div>
      </div>
      <div class="rounded-2xl border border-slate-200 p-4" style="background: var(--card)">
        <div class="text-[11px] text-slate-600 font-semibold">Sudah Ada Pengampu</div>
        <div class="text-2xl font-black text-indigo-400 mt-1">{{ subjects.filter(s => (s.teachers_count || 0) > 0).length }}</div>
      </div>
      <div class="rounded-2xl border border-slate-200 p-4" style="background: var(--card)">
        <div class="text-[11px] text-slate-600 font-semibold">Belum Ada Pengampu</div>
        <div class="text-2xl font-black text-rose-400 mt-1">{{ subjects.filter(s => (s.teachers_count || 0) === 0).length }}</div>
      </div>
    </div>

    <!-- Table Container -->
    <div class="rounded-2xl border border-slate-200 overflow-hidden" style="background: var(--card)">
      <div class="p-5 border-b border-slate-200 flex flex-wrap items-center justify-between gap-4 bg-slate-100">
        <div class="font-bold text-sm">Daftar Mata Pelajaran ({{ filteredSubjects.length }})</div>
        <div class="flex flex-wrap items-center gap-3">
          <select
            v-model="filterKategori"
            class="bg-black/20 border border-slate-200 rounded-xl px-3 py-2 text-xs text-slate-900 outline-none focus:border-indigo-500"
          >
            <option value="" class="bg-[#ffffff]">Semua Kategori</option>
            <option v-for="kat in kategoriList" :key="kat" :value="kat" class="bg-[#ffffff]">{{ kat }}</option>
          </select>
          <input
            v-model="searchQuery"
            type="text"
            placeholder="🔍 Cari mapel atau nama guru..."
            class="bg-black/20 border border-slate-200 rounded-xl px-4 py-2 text-xs text-slate-900 placeholder-slate-500 outline-none focus:border-indigo-500 w-64"
          />
        </div>
      </div>

      <div class="overflow-x-auto">
        <table class="w-full text-left">
          <thead>
            <tr class="border-b border-slate-200 bg-black/20">
              <th class="px-5 py-3.5 text-[10px] font-semibold text-slate-500 uppercase tracking-wider">Mata Pelajaran</th>
              <th class="px-5 py-3.5 text-[10px] font-semibold text-slate-500 uppercase tracking-wider">Kategori / Target</th>
              <th class="px-5 py-3.5 text-[10px] font-semibold text-slate-500 uppercase tracking-wider">KKM</th>
              <th class="px-5 py-3.5 text-[10px] font-semibold text-slate-500 uppercase tracking-wider">Guru Pengampu (M2M)</th>
              <th class="px-5 py-3.5 text-[10px] font-semibold text-slate-500 uppercase tracking-wider">Status</th>
              <th class="px-5 py-3.5 text-[10px] font-semibold text-slate-500 uppercase tracking-wider text-right">Aksi</th>
            </tr>
          </thead>
          <tbody>
            <tr v-if="filteredSubjects.length === 0">
              <td colspan="6" class="px-5 py-12 text-center text-sm text-slate-500">
                Belum ada mata pelajaran ditemukan.
              </td>
            </tr>
            <tr
              v-for="sub in filteredSubjects"
              :key="sub.id_mapel"
              class="border-b border-slate-200 hover:bg-slate-100 transition-colors"
              :class="{ 'opacity-50': !sub.is_active }"
            >
              <td class="px-5 py-3.5">
                <div class="font-bold text-sm text-slate-900">{{ sub.nama_mapel }}</div>
                <div v-if="sub.nama_resmi_rapor" class="text-[11px] text-indigo-500 font-semibold mt-0.5">
                  Rapor: {{ sub.nama_resmi_rapor }}
                </div>
                <div v-if="sub.grup_rapor_produktif" class="text-[10px] text-emerald-600 font-bold mt-0.5">
                  🔗 Grup 1 Nilai Produktif: {{ sub.grup_rapor_produktif }}
                </div>
                <div class="flex items-center gap-2 mt-0.5">
                  <span class="text-[10px] text-slate-600">Dipakai di {{ sub.class_subjects_count ?? 0 }} kelas</span>
                </div>
              </td>
              <td class="px-5 py-3.5 text-xs">
                <span class="px-2 py-0.5 rounded bg-slate-100 border border-slate-200 text-slate-800 font-semibold">
                  {{ sub.kategori_mapel }}
                </span>
                <div class="text-[11px] text-slate-600 mt-1" v-if="sub.tingkat || sub.jurusan">
                  {{ sub.tingkat || 'Semua Tingkat' }} • {{ sub.jurusan || 'Semua Jurusan' }}
                </div>
              </td>
              <td class="px-5 py-3.5">
                <span class="px-2.5 py-1 rounded-lg bg-emerald-500/10 text-emerald-400 border border-emerald-500/20 font-mono text-xs font-bold">
                  {{ sub.kkm ?? 75 }}
                </span>
              </td>
              <td class="px-5 py-3.5 max-w-xs">
                <div v-if="sub.teachers && sub.teachers.length > 0" class="flex flex-wrap gap-1">
                  <span
                    v-for="t in sub.teachers"
                    :key="t.id_guru"
                    class="px-2 py-0.5 bg-violet-500/10 text-violet-300 border border-violet-500/20 rounded-md text-[10px] font-semibold"
                  >
                    {{ t.nama_guru }}
                  </span>
                </div>
                <span v-else class="text-xs text-slate-500 italic">Belum ada guru pengampu</span>
              </td>
              <td class="px-5 py-3.5">
                <span
                  class="px-2 py-0.5 rounded-full text-[10px] font-bold border"
                  :class="sub.is_active ? 'bg-emerald-500/10 text-emerald-400 border-emerald-500/20' : 'bg-rose-500/10 text-rose-400 border-rose-500/20'"
                >
                  {{ sub.is_active ? 'Aktif' : 'Nonaktif' }}
                </span>
              </td>
              <td class="px-5 py-3.5 text-right">
                <div class="inline-flex items-center gap-1.5">
                  <button
                    @click="openEditModal(sub)"
                    class="px-2.5 py-1.5 bg-indigo-500/10 hover:bg-indigo-500 hover:text-slate-900 text-indigo-400 text-[11px] font-bold rounded-lg border border-indigo-500/20 transition-all"
                  >
                    ✏️ Edit & Pengampu
                  </button>
                  <button
                    @click="deleteMapel(sub)"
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

    <!-- MODAL CREATE / EDIT MAPEL -->
    <div v-if="showModal" class="fixed inset-0 z-[100] bg-black/70 backdrop-blur-sm flex items-center justify-center p-4">
      <div class="bg-[#f1f5f9] border border-slate-200 rounded-2xl w-full max-w-2xl max-h-[90vh] flex flex-col shadow-2xl overflow-hidden">
        <div class="px-6 py-4 border-b border-slate-200 bg-indigo-600/20 flex items-center justify-between">
          <h3 class="font-black text-base text-slate-900">
            {{ isEditing ? '✏️ Edit Mata Pelajaran & Guru Pengampu' : '➕ Tambah Mata Pelajaran' }}
          </h3>
          <button @click="showModal = false" class="text-slate-600 hover:text-slate-900 text-xl font-bold">×</button>
        </div>

        <form @submit.prevent="submitForm" class="p-6 space-y-4 overflow-y-auto">
          <div>
            <label class="block text-[11px] uppercase font-bold text-slate-600 mb-1.5">Nama Resmi Rapor (Opsional)</label>
            <input
              v-model="form.nama_resmi_rapor"
              type="text"
              placeholder="Contoh: Produk Kreatif dan Kewirausahaan (jika kosong, memakai nama mapel di atas)"
              class="w-full bg-[#f8fafc] border border-slate-200 rounded-xl px-3.5 py-2.5 text-sm text-slate-900 focus:border-indigo-500 outline-none"
            />
          </div>

          <div>
            <label class="block text-[11px] uppercase font-bold text-slate-600 mb-1.5">Grup Rapor Produktif / 1 Nilai Rapor (Opsional)</label>
            <input
              v-model="form.grup_rapor_produktif"
              type="text"
              placeholder="Contoh: Dasar-Dasar TJKT atau Konsentrasi Keahlian TKJ (samakan nama grup antar sub-mapel)"
              class="w-full bg-[#f8fafc] border border-slate-200 rounded-xl px-3.5 py-2.5 text-sm text-slate-900 focus:border-indigo-500 outline-none"
            />
            <p class="text-[10px] text-slate-500 mt-1">Jika beberapa sub-mapel produktif memiliki nama grup yang sama, nilainya otomatis dirata-ratakan menjadi 1 nilai di Leger &amp; Rapor.</p>
          </div>

          <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
            <div class="sm:col-span-2">
              <label class="block text-[11px] uppercase font-bold text-slate-600 mb-1.5">Nama Mata Pelajaran *</label>
              <input
                v-model="form.nama_mapel"
                type="text"
                required
                placeholder="Contoh: Matematika X / Pemrograman Web"
                class="w-full bg-[#f8fafc] border border-slate-200 rounded-xl px-3.5 py-2.5 text-sm text-slate-900 focus:border-indigo-500 outline-none"
              />
            </div>
            <div>
              <label class="block text-[11px] uppercase font-bold text-slate-600 mb-1.5">KKM (0-100) *</label>
              <input
                v-model.number="form.kkm"
                type="number"
                min="0"
                max="100"
                required
                class="w-full bg-[#f8fafc] border border-slate-200 rounded-xl px-3.5 py-2.5 text-sm text-slate-900 focus:border-indigo-500 outline-none font-mono"
              />
            </div>
          </div>

          <div>
            <label class="block text-[11px] uppercase font-bold text-slate-600 mb-1.5">Nama Resmi Rapor (Opsional)</label>
            <input
              v-model="form.nama_resmi_rapor"
              type="text"
              placeholder="Contoh: Produk Kreatif dan Kewirausahaan (jika kosong, memakai nama mapel di atas)"
              class="w-full bg-[#f8fafc] border border-slate-200 rounded-xl px-3.5 py-2.5 text-sm text-slate-900 focus:border-indigo-500 outline-none"
            />
          </div>

          <div>
            <label class="block text-[11px] uppercase font-bold text-slate-600 mb-1.5">Grup Rapor Produktif / 1 Nilai Rapor (Opsional)</label>
            <input
              v-model="form.grup_rapor_produktif"
              type="text"
              placeholder="Contoh: Dasar-Dasar TJKT atau Konsentrasi Keahlian TKJ (samakan nama grup antar sub-mapel)"
              class="w-full bg-[#f8fafc] border border-slate-200 rounded-xl px-3.5 py-2.5 text-sm text-slate-900 focus:border-indigo-500 outline-none"
            />
            <p class="text-[10px] text-slate-500 mt-1">Jika beberapa sub-mapel produktif memiliki nama grup yang sama, nilainya otomatis dirata-ratakan menjadi 1 nilai di Leger &amp; Rapor.</p>
          </div>

          <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
              <label class="block text-[11px] uppercase font-bold text-slate-600 mb-1.5">Kelompok Cetak KHS &amp; Rapor</label>
              <select
                v-model="form.kelompok_rapor"
                class="w-full bg-[#f8fafc] border border-slate-200 rounded-xl px-3.5 py-2.5 text-sm text-slate-900 focus:border-indigo-500 outline-none"
              >
                <option value="">Otomatis (Ikuti Kategori)</option>
                <option value="UMUM">I. Kelompok Mata Pelajaran Umum</option>
                <option value="KEJURUAN">II. Kelompok Mata Pelajaran Kejuruan</option>
                <option value="DASAR_KEAHLIAN">III. Dasar Program Keahlian (Sub-Mapel Produktif)</option>
              </select>
            </div>
            <div>
              <label class="block text-[11px] uppercase font-bold text-slate-600 mb-1.5">Urutan Baris di Rapor / KHS</label>
              <input
                v-model.number="form.urutan_rapor"
                type="number"
                min="1"
                max="999"
                placeholder="99"
                class="w-full bg-[#f8fafc] border border-slate-200 rounded-xl px-3.5 py-2.5 text-sm text-slate-900 focus:border-indigo-500 outline-none font-mono"
              />
            </div>
          </div>

          <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
            <div>
              <label class="block text-[11px] uppercase font-bold text-slate-600 mb-1.5">Kategori Mapel *</label>
              <input
                v-model="form.kategori_mapel"
                list="kategori-options"
                required
                placeholder="Umum / Kejuruan"
                class="w-full bg-[#f8fafc] border border-slate-200 rounded-xl px-3.5 py-2.5 text-sm text-slate-900 focus:border-indigo-500 outline-none"
              />
              <datalist id="kategori-options">
                <option v-for="k in kategoriOptions" :key="k" :value="k" />
              </datalist>
            </div>
            <div>
              <label class="block text-[11px] uppercase font-bold text-slate-600 mb-1.5">Tingkat (Opsional)</label>
              <input
                v-model="form.tingkat"
                list="mapel-tingkat-options"
                placeholder="Semua / X / XI / XII"
                class="w-full bg-[#f8fafc] border border-slate-200 rounded-xl px-3.5 py-2.5 text-sm text-slate-900 focus:border-indigo-500 outline-none"
              />
              <datalist id="mapel-tingkat-options">
                <option v-for="t in tingkatOptions" :key="t" :value="t" />
              </datalist>
            </div>
            <div>
              <label class="block text-[11px] uppercase font-bold text-slate-600 mb-1.5">Jurusan (Opsional)</label>
              <input
                v-model="form.jurusan"
                list="mapel-jurusan-options"
                placeholder="Semua / UMUM / TJKT"
                class="w-full bg-[#f8fafc] border border-slate-200 rounded-xl px-3.5 py-2.5 text-sm text-slate-900 focus:border-indigo-500 outline-none"
              />
              <datalist id="mapel-jurusan-options">
                <option v-for="j in jurusanOptions" :key="j" :value="j" />
              </datalist>
            </div>
          </div>

          <!-- Many-to-Many Guru Pengampu -->
          <div>
            <div class="flex items-center justify-between mb-2">
              <label class="text-[11px] uppercase font-bold text-slate-600">
                Guru Pengampu Mapel ({{ form.teacher_ids.length }} guru dipilih)
              </label>
              <input
                v-model="teacherSearch"
                type="text"
                placeholder="Cari nama/kode guru..."
                class="bg-[#f8fafc] border border-slate-200 rounded-lg px-2.5 py-1 text-xs text-slate-900 w-48 outline-none focus:border-indigo-500"
              />
            </div>
            <div class="max-h-48 overflow-y-auto grid grid-cols-1 sm:grid-cols-2 gap-2 p-3 bg-black/20 rounded-xl border border-slate-200">
              <label
                v-for="guru in filteredTeachersForModal"
                :key="guru.id_guru"
                class="flex items-center gap-2 p-2 rounded-lg border text-xs cursor-pointer transition-colors"
                :class="form.teacher_ids.includes(guru.id_guru) ? 'bg-violet-600/20 border-violet-500/50 text-white' : 'bg-slate-100 border-slate-200 text-slate-700 hover:bg-slate-100'"
              >
                <input type="checkbox" :value="guru.id_guru" v-model="form.teacher_ids" class="rounded bg-slate-800 border-slate-200 text-violet-600" />
                <div class="min-w-0">
                  <div class="font-semibold truncate">{{ guru.nama_guru }}</div>
                  <div class="text-[10px] text-slate-600 font-mono">Kode: {{ guru.kode_guru || '-' }}</div>
                </div>
              </label>
              <div v-if="filteredTeachersForModal.length === 0" class="col-span-2 text-center text-xs text-slate-500 py-3">
                Tidak ada guru tersedia.
              </div>
            </div>
          </div>

          <div v-if="isEditing" class="flex items-center gap-2 pt-1">
            <input type="checkbox" id="mapel_active" v-model="form.is_active" class="rounded bg-slate-800 border-slate-200 text-indigo-600" />
            <label for="mapel_active" class="text-xs font-semibold text-slate-700 cursor-pointer">Mata Pelajaran Aktif</label>
          </div>

          <div class="pt-4 border-t border-slate-200 flex justify-end gap-2">
            <button type="button" @click="showModal = false" class="px-4 py-2 bg-slate-100 hover:bg-slate-100 rounded-xl text-xs font-bold text-slate-700">
              Batal
            </button>
            <button type="submit" :disabled="form.processing" class="px-5 py-2 bg-indigo-600 hover:bg-indigo-500 rounded-xl text-xs font-bold text-white disabled:opacity-50">
              {{ form.processing ? 'Menyimpan...' : (isEditing ? 'Simpan Perubahan' : 'Simpan Mapel') }}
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
  subjects: Array,
  teachers: Array,
});

const page = usePage();

const searchQuery = ref('');
const filterKategori = ref('');
const teacherSearch = ref('');

const showModal = ref(false);
const isEditing = ref(false);
const editingId = ref(null);

const defaultKkm = computed(() => page.props.app?.settings?.default_kkm ?? 75);
const tingkatOptions = computed(() => page.props.app?.settings?.tingkat_options || ['X', 'XI', 'XII']);
const jurusanOptions = computed(() => page.props.app?.settings?.jurusan_options || ['UMUM']);
const kategoriOptions = computed(() => page.props.app?.settings?.kategori_mapel_options || ['Umum', 'Kejuruan', 'Muatan Lokal', 'Pilihan']);

const form = useForm({
  nama_mapel: '',
  nama_resmi_rapor: '',
  grup_rapor_produktif: '',
  kategori_mapel: 'Umum',
  kelompok_rapor: '',
  urutan_rapor: 99,
  tingkat: '',
  jurusan: '',
  kkm: 75,
  teacher_ids: [],
  is_active: true,
});

const kategoriList = computed(() => {
  const set = new Set((props.subjects || []).map((s) => s.kategori_mapel).filter(Boolean));
  return Array.from(set).sort();
});

const filteredSubjects = computed(() => {
  return (props.subjects || []).filter((s) => {
    if (filterKategori.value && s.kategori_mapel !== filterKategori.value) return false;
    if (!searchQuery.value) return true;
    const q = searchQuery.value.toLowerCase();
    const matchName = s.nama_mapel?.toLowerCase().includes(q);
    const matchTeacher = (s.teachers || []).some((t) => t.nama_guru.toLowerCase().includes(q));
    return matchName || matchTeacher;
  });
});

const filteredTeachersForModal = computed(() => {
  const list = props.teachers || [];
  if (!teacherSearch.value) return list;
  const q = teacherSearch.value.toLowerCase();
  return list.filter(
    (t) =>
      t.nama_guru?.toLowerCase().includes(q) ||
      (t.kode_guru && String(t.kode_guru).includes(q))
  );
});

const openCreateModal = () => {
  isEditing.value = false;
  editingId.value = null;
  form.reset();
  form.kategori_mapel = kategoriOptions.value[0] || 'Umum';
  form.kkm = defaultKkm.value;
  form.teacher_ids = [];
  form.is_active = true;
  teacherSearch.value = '';
  showModal.value = true;
};

const openEditModal = (sub) => {
  isEditing.value = true;
  editingId.value = sub.id_mapel;
  form.nama_mapel = sub.nama_mapel;
  form.nama_resmi_rapor = sub.nama_resmi_rapor || '';
  form.grup_rapor_produktif = sub.grup_rapor_produktif || '';
  form.kategori_mapel = sub.kategori_mapel || 'Umum';
  form.kelompok_rapor = sub.kelompok_rapor || '';
  form.urutan_rapor = sub.urutan_rapor ?? 99;
  form.tingkat = sub.tingkat || '';
  form.jurusan = sub.jurusan || '';
  form.kkm = sub.kkm ?? defaultKkm.value;
  form.teacher_ids = (sub.teachers || []).map((t) => t.id_guru);
  form.is_active = !!sub.is_active;
  teacherSearch.value = '';
  showModal.value = true;
};

const submitForm = () => {
  if (isEditing.value) {
    form.put(`/admin/mapel/${editingId.value}`, {
      preserveScroll: true,
      onSuccess: () => { showModal.value = false; },
    });
  } else {
    form.post('/admin/mapel', {
      preserveScroll: true,
      onSuccess: () => { showModal.value = false; },
    });
  }
};

const deleteMapel = (sub) => {
  if (!confirm(`Hapus / nonaktifkan mata pelajaran "${sub.nama_mapel}"?`)) return;
  router.delete(`/admin/mapel/${sub.id_mapel}`, { preserveScroll: true });
};
</script>

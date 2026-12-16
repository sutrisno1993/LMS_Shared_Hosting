<template>
  <Head :title="`Kelola Tugas — ${session?.subject?.nama_mapel || 'Sesi KBM'}`" />

  <AppLayout
    title="Kelola Tugas &amp; Project Sesi"
    :subtitle="`${session?.subject?.nama_mapel || 'Mata Pelajaran'} — ${session?.clas?.nama_kelas || 'Kelas'}`"
  >
    <div class="space-y-5">
      <!-- Header + Actions -->
      <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h2 class="text-lg font-bold text-slate-900">📋 Daftar Tugas Sesi Ini</h2>
          <p class="text-xs text-slate-500">Kelola tugas harian &amp; project untuk sesi pembelajaran ini</p>
        </div>
        <div class="flex items-center gap-2.5">
          <Link
            :href="`/guru/sesi-kbm/${session.id}`"
            class="px-3.5 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 hover:text-slate-900 text-xs font-bold rounded-xl border border-slate-200 transition-colors"
          >
            ← Kembali ke Sesi KBM
          </Link>
          <button
            type="button"
            @click="openCreateModal"
            class="px-4 py-2 bg-indigo-600 hover:bg-indigo-500 text-white text-xs sm:text-sm font-bold rounded-xl transition-colors flex items-center gap-2 cursor-pointer"
          >
            ➕ Buat Tugas
          </button>
        </div>
      </div>

      <!-- Assignments List -->
      <div v-if="assignments.length === 0" class="text-center py-12 text-slate-500 rounded-2xl border border-slate-200" style="background: var(--card)">
        <div class="text-2xl mb-2">📭</div>
        <div class="text-sm font-semibold text-slate-700">Belum ada tugas untuk sesi ini.</div>
        <div class="text-xs text-slate-500 mt-1">Klik tombol <strong>➕ Buat Tugas</strong> di kanan atas untuk membuat tugas baru.</div>
      </div>

      <div v-else class="space-y-3">
        <div
          v-for="assignment in assignments"
          :key="assignment.id_tugas"
          class="rounded-2xl border border-slate-200 p-4 transition-all hover:border-indigo-500/40"
          style="background: var(--card)"
        >
          <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-4">
            <div class="flex-1 min-w-0">
              <div class="flex items-center gap-2 flex-wrap">
                <span
                  class="px-2.5 py-1 rounded-lg text-[10px] font-bold"
                  :class="assignment.tipe === 'PROJECT' ? 'bg-amber-500/20 text-amber-400 border border-amber-500/30' : 'bg-sky-500/20 text-sky-400 border border-sky-500/30'"
                >
                  {{ assignment.tipe }}
                </span>
                <span
                  class="px-2.5 py-1 rounded-lg text-[10px] font-bold"
                  :class="[
                    assignment.status === 'AKTIF' && 'bg-green-500/20 text-green-400 border border-green-500/30',
                    assignment.status === 'DRAFT' && 'bg-slate-500/20 text-slate-600 border border-slate-500/30',
                    assignment.status === 'SELESAI' && 'bg-blue-500/20 text-blue-400 border border-blue-500/30',
                    assignment.status === 'DITUTUP' && 'bg-red-500/20 text-red-400 border border-red-500/30',
                  ]"
                >
                  {{ assignment.status }}
                </span>
                <span v-if="assignment.submission_stats" class="text-xs text-slate-600">
                  📥 {{ assignment.submission_stats.sudah_kumpul }}/{{ assignment.submission_stats.total_siswa }} ({{ assignment.submission_stats.persentase_kumpul }}%)
                </span>
                <span v-if="assignment.submission_stats && assignment.submission_stats.rata_rata_nilai" class="text-xs text-emerald-400 font-bold">
                  📊 Rata-rata: {{ assignment.submission_stats.rata_rata_nilai }}
                </span>
              </div>
              <h3 class="font-bold text-slate-900 mt-2 truncate">{{ assignment.judul }}</h3>
              <p v-if="assignment.deskripsi" class="text-xs text-slate-500 mt-1 line-clamp-2">{{ assignment.deskripsi }}</p>
              <div class="flex flex-wrap items-center gap-4 mt-2 text-[11px] text-slate-500">
                <span>📅 Deadline: {{ formatDateTime(assignment.deadline) }}</span>
                <span>📁 Max: {{ assignment.max_file_mb }}MB</span>
                <span>📎 {{ assignment.allowed_ext?.join(', ') || '-' }}</span>
              </div>
            </div>

            <div class="flex items-center gap-2 flex-shrink-0">
              <Link
                :href="`/guru/sesi-kbm/${session.id}/tugas/${assignment.id_tugas}`"
                class="px-3 py-1.5 bg-slate-100 hover:bg-slate-200 text-slate-700 hover:text-slate-900 text-xs font-bold rounded-lg border border-slate-200 transition-colors"
              >
                👁️ Detail
              </Link>
              <button
                type="button"
                @click="editAssignment(assignment)"
                class="px-3 py-1.5 bg-indigo-500/15 hover:bg-indigo-500/25 text-indigo-500 text-xs font-bold rounded-lg border border-indigo-500/20 transition-colors cursor-pointer"
              >
                ✏️ Edit
              </button>
              <button
                type="button"
                @click="toggleStatus(assignment)"
                class="px-3 py-1.5 text-xs font-bold rounded-lg transition-colors cursor-pointer"
                :class="assignment.status === 'AKTIF' ? 'bg-red-500/20 text-red-400 hover:bg-red-500/30' : 'bg-green-500/20 text-green-400 hover:bg-green-500/30'"
              >
                {{ assignment.status === 'AKTIF' ? '🔒 Tutup' : '🔓 Buka' }}
              </button>
              <button
                type="button"
                @click="confirmDelete(assignment)"
                class="px-3 py-1.5 bg-rose-500/20 hover:bg-rose-500/30 text-rose-400 text-xs font-bold rounded-lg border border-rose-500/20 transition-colors cursor-pointer"
              >
                🗑️
              </button>
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- Create/Edit Modal -->
    <Teleport to="body">
      <div v-if="showCreateModal || editingAssignment" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/70 backdrop-blur-sm">
        <div class="w-full max-w-2xl rounded-2xl border border-slate-200 p-6 space-y-5 overflow-y-auto max-h-[90vh] shadow-2xl" style="background: var(--card)">
          <div class="flex items-center justify-between pb-3 border-b border-slate-200">
            <h2 class="text-base font-black text-slate-900">{{ editingAssignment ? '✏️ Edit Tugas' : '➕ Buat Tugas Baru' }}</h2>
            <button type="button" @click="closeModal" class="text-slate-500 hover:text-slate-900 text-xl leading-none cursor-pointer">✕</button>
          </div>

          <form @submit.prevent="saveAssignment" class="space-y-4">
            <div>
              <label class="block text-xs font-bold text-slate-600 mb-1">Judul Tugas *</label>
              <input
                v-model="form.judul"
                type="text"
                required
                class="w-full bg-slate-100 border border-slate-200 rounded-xl px-3 py-2.5 text-sm text-slate-900 placeholder-slate-400 outline-none focus:border-indigo-500"
                placeholder="Contoh: Tugas Membuat Flowchart Algoritma Sorting"
              >
            </div>

            <div>
              <label class="block text-xs font-bold text-slate-600 mb-1">Deskripsi</label>
              <textarea
                v-model="form.deskripsi"
                rows="3"
                class="w-full bg-slate-100 border border-slate-200 rounded-xl px-3 py-2.5 text-sm text-slate-900 placeholder-slate-400 outline-none focus:border-indigo-500 resize-none"
                placeholder="Instruksi pengerjaan, kriteria penilaian, referensi, dll."
              ></textarea>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">Tipe *</label>
                <select
                  v-model="form.tipe"
                  required
                  class="w-full bg-slate-100 border border-slate-200 rounded-xl px-3 py-2.5 text-sm text-slate-900 outline-none focus:border-indigo-500"
                >
                  <option value="HARIAN">📝 Harian</option>
                  <option value="PROJECT">🏗️ Project</option>
                </select>
              </div>
              <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">Status *</label>
                <select
                  v-model="form.status"
                  required
                  class="w-full bg-slate-100 border border-slate-200 rounded-xl px-3 py-2.5 text-sm text-slate-900 outline-none focus:border-indigo-500"
                >
                  <option value="DRAFT">📝 Draft</option>
                  <option value="AKTIF">✅ Aktif</option>
                  <option v-if="editingAssignment" value="SELESAI">✅ Selesai</option>
                  <option v-if="editingAssignment" value="DITUTUP">🔒 Ditutup</option>
                </select>
              </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">Tanggal *</label>
                <input
                  v-model="form.deadline_date"
                  type="date"
                  required
                  class="w-full bg-slate-100 border border-slate-200 rounded-xl px-3 py-2.5 text-sm text-slate-900 outline-none focus:border-indigo-500"
                >
              </div>
              <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">Waktu *</label>
                <input
                  v-model="form.deadline_time"
                  type="time"
                  required
                  class="w-full bg-slate-100 border border-slate-200 rounded-xl px-3 py-2.5 text-sm text-slate-900 outline-none focus:border-indigo-500"
                >
              </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">Max File (MB)</label>
                <input
                  v-model.number="form.max_file_mb"
                  type="number"
                  min="1"
                  max="100"
                  class="w-full bg-slate-100 border border-slate-200 rounded-xl px-3 py-2.5 text-sm text-slate-900 outline-none focus:border-indigo-500"
                >
              </div>
              <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">Ekstensi Diizinkan (pisah koma)</label>
                <input
                  v-model="form.allowed_ext_str"
                  type="text"
                  class="w-full bg-slate-100 border border-slate-200 rounded-xl px-3 py-2.5 text-sm text-slate-900 placeholder-slate-400 outline-none focus:border-indigo-500"
                  placeholder="pdf, doc, docx, jpg, jpeg, png, xlsx, zip"
                >
              </div>
            </div>

            <div class="flex gap-3 pt-4 border-t border-slate-200">
              <button
                type="button"
                @click="closeModal"
                class="flex-1 py-2.5 rounded-xl text-sm font-bold border border-slate-200 bg-slate-100 hover:bg-slate-200 text-slate-700 hover:text-slate-900 transition-colors cursor-pointer"
              >
                Batal
              </button>
              <button
                type="submit"
                :disabled="saving"
                class="flex-1 py-2.5 rounded-xl text-sm font-bold text-white bg-indigo-600 hover:bg-indigo-500 transition-colors disabled:opacity-50 cursor-pointer"
              >
                {{ saving ? '⏳ Menyimpan...' : (editingAssignment ? '💾 Update Tugas' : '🚀 Buat Tugas') }}
              </button>
            </div>
          </form>
        </div>
      </div>
    </Teleport>

    <!-- Delete Confirm Modal -->
    <Teleport to="body">
      <div v-if="deletingAssignment" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/70 backdrop-blur-sm">
        <div class="w-full max-w-md rounded-2xl border border-slate-200 p-6 space-y-5 shadow-2xl" style="background: var(--card)">
          <h3 class="text-base font-bold text-slate-900">🗑️ Hapus Tugas?</h3>
          <p class="text-sm text-slate-600">
            Tugas "<strong class="text-slate-900">{{ deletingAssignment.judul }}</strong>" dan semua pengumpulan siswa akan dihapus permanen. Tindakan ini tidak bisa dibatalkan.
          </p>
          <div class="flex gap-3">
            <button
              type="button"
              @click="deletingAssignment = null"
              class="flex-1 py-2.5 rounded-xl text-sm font-bold border border-slate-200 bg-slate-100 hover:bg-slate-200 text-slate-700 hover:text-slate-900 transition-colors cursor-pointer"
            >
              Batal
            </button>
            <button
              type="button"
              @click="executeDelete"
              class="flex-1 py-2.5 rounded-xl text-sm font-bold text-white bg-rose-600 hover:bg-rose-500 transition-colors cursor-pointer"
            >
              Ya, Hapus
            </button>
          </div>
        </div>
      </div>
    </Teleport>
  </AppLayout>
</template>

<script setup>
import { ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';

const props = defineProps({
  session: Object,
  assignments: Array,
});

const showCreateModal = ref(false);
const editingAssignment = ref(null);
const deletingAssignment = ref(null);
const saving = ref(false);
const form = ref({
  judul: '',
  deskripsi: '',
  tipe: 'HARIAN',
  status: 'AKTIF',
  deadline_date: '',
  deadline_time: '23:59',
  max_file_mb: 20,
  allowed_ext_str: 'pdf, doc, docx, jpg, jpeg, png, xlsx, zip',
});

const toLocalDateInput = (d) => {
  const pad = (n) => String(n).padStart(2, '0');
  return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
};

const toLocalTimeInput = (d) => {
  const pad = (n) => String(n).padStart(2, '0');
  return `${pad(d.getHours())}:${pad(d.getMinutes())}`;
};

const openCreateModal = () => {
  editingAssignment.value = null;
  const tomorrow = new Date(Date.now() + 24 * 60 * 60 * 1000);
  form.value = {
    judul: '',
    deskripsi: '',
    tipe: 'HARIAN',
    status: 'AKTIF',
    deadline_date: toLocalDateInput(tomorrow),
    deadline_time: '23:59',
    max_file_mb: 20,
    allowed_ext_str: 'pdf, doc, docx, jpg, jpeg, png, xlsx, zip',
  };
  showCreateModal.value = true;
};

const editAssignment = (a) => {
  editingAssignment.value = a;
  const deadlineDate = a.deadline ? new Date(a.deadline) : null;
  form.value = {
    judul: a.judul,
    deskripsi: a.deskripsi || '',
    tipe: a.tipe,
    status: a.status,
    deadline_date: deadlineDate ? toLocalDateInput(deadlineDate) : '',
    deadline_time: deadlineDate ? toLocalTimeInput(deadlineDate) : '23:59',
    max_file_mb: a.max_file_mb,
    allowed_ext_str: a.allowed_ext?.join(', ') || 'pdf, doc, docx, jpg, jpeg, png, xlsx, zip',
  };
  showCreateModal.value = true;
};

const closeModal = () => {
  showCreateModal.value = false;
  editingAssignment.value = null;
};

const saveAssignment = () => {
  saving.value = true;
  const deadlineStr = form.value.deadline_date && form.value.deadline_time
    ? `${form.value.deadline_date} ${form.value.deadline_time}:00`
    : null;

  const payload = {
    judul: form.value.judul,
    deskripsi: form.value.deskripsi,
    tipe: form.value.tipe,
    status: form.value.status,
    max_file_mb: form.value.max_file_mb,
    allowed_ext: form.value.allowed_ext_str.split(',').map(s => s.trim()).filter(Boolean),
    deadline: deadlineStr,
  };

  const url = editingAssignment.value
    ? `/guru/sesi-kbm/${props.session.id}/tugas/${editingAssignment.value.id_tugas}`
    : `/guru/sesi-kbm/${props.session.id}/tugas`;

  const method = editingAssignment.value ? 'put' : 'post';

  router[method](url, payload, {
    onSuccess: () => {
      const wasEdit = !!editingAssignment.value;
      closeModal();
      window.dispatchEvent(new CustomEvent('toast', {
        detail: { message: wasEdit ? 'Tugas diperbarui.' : 'Tugas berhasil dibuat.', type: 'success' }
      }));
    },
    onError: (errors) => {
      const firstErr = errors ? Object.values(errors)[0] : null;
      window.dispatchEvent(new CustomEvent('toast', {
        detail: { message: firstErr || 'Gagal menyimpan tugas.', type: 'error' }
      }));
    },
    onFinish: () => { saving.value = false; },
  });
};

const confirmDelete = (a) => {
  deletingAssignment.value = a;
};

const executeDelete = () => {
  router.delete(`/guru/sesi-kbm/${props.session.id}/tugas/${deletingAssignment.value.id_tugas}`, {
    onSuccess: () => {
      deletingAssignment.value = null;
      window.dispatchEvent(new CustomEvent('toast', {
        detail: { message: 'Tugas dihapus.', type: 'success' }
      }));
    },
    onError: () => {
      window.dispatchEvent(new CustomEvent('toast', {
        detail: { message: 'Gagal menghapus tugas.', type: 'error' }
      }));
    },
  });
};

const toggleStatus = (a) => {
  router.post(`/guru/sesi-kbm/${props.session.id}/tugas/${a.id_tugas}/toggle`, {}, {
    onSuccess: () => {
      window.dispatchEvent(new CustomEvent('toast', {
        detail: { message: `Status diubah ke ${a.status === 'AKTIF' ? 'DITUTUP' : 'AKTIF'}.`, type: 'success' }
      }));
    },
  });
};

const formatDateTime = (dt) => {
  if (!dt) return '-';
  const d = new Date(dt);
  return d.toLocaleDateString('id-ID', { weekday: 'short', day: '2-digit', month: 'short', year: 'numeric' }) + ' ' + d.toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' });
};
</script>

<template>
  <div class="space-y-5">
    <!-- Header + Create Button -->
    <div class="flex items-center justify-between">
      <div>
        <h2 class="text-lg font-bold text-slate-900">📋 Daftar Tugas</h2>
        <p class="text-xs text-slate-500">Kelola tugas harian & project untuk sesi ini</p>
      </div>
      <button @click="showCreateModal = true" class="px-4 py-2 bg-indigo-600 hover:bg-indigo-500 text-white text-sm font-bold rounded-xl transition-colors flex items-center gap-2">
        ➕ Buat Tugas
      </button>
    </div>

    <!-- Assignments List -->
    <div v-if="assignments.length === 0" class="text-center py-10 text-slate-500 bg-slate-100 rounded-2xl border border-slate-200">
      Belum ada tugas untuk sesi ini. Klik "Buat Tugas" untuk memulai.
    </div>

    <div v-else class="space-y-3">
      <div v-for="assignment in assignments" :key="assignment.id_tugas"
           class="rounded-2xl border border-slate-200 p-4 transition-all hover:border-indigo-500/30"
           style="background: var(--card)">
        <div class="flex items-start justify-between gap-4">
          <div class="flex-1 min-w-0">
            <div class="flex items-center gap-3 flex-wrap">
              <span class="px-2.5 py-1 rounded-lg text-[10px] font-bold"
                    :class="assignment.tipe === 'PROJECT' ? 'bg-amber-500/20 text-amber-400 border border-amber-500/30' : 'bg-sky-500/20 text-sky-400 border border-sky-500/30'">
                {{ assignment.tipe }}
              </span>
              <span class="px-2.5 py-1 rounded-lg text-[10px] font-bold"
                    :class="[
                      assignment.status === 'AKTIF' && 'bg-green-500/20 text-green-400 border border-green-500/30',
                      assignment.status === 'DRAFT' && 'bg-slate-500/20 text-slate-600 border border-slate-500/30',
                      assignment.status === 'SELESAI' && 'bg-blue-500/20 text-blue-400 border border-blue-500/30',
                      assignment.status === 'DITUTUP' && 'bg-red-500/20 text-red-400 border border-red-500/30',
                    ]">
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
            <div class="flex items-center gap-4 mt-2 text-[10px] text-slate-500">
              <span>📅 Deadline: {{ formatDateTime(assignment.deadline) }}</span>
              <span>📁 Max: {{ assignment.max_file_mb }}MB</span>
              <span>📎 {{ assignment.allowed_ext?.join(', ') || '-' }}</span>
            </div>
          </div>

          <div class="flex items-center gap-2 flex-shrink-0">
            <Link :href="`/guru/sesi-kbm/${session.id}/tugas/${assignment.id_tugas}`"
                         class="px-3 py-1.5 bg-slate-100 hover:bg-slate-100 text-slate-700 hover:text-slate-900 text-xs font-bold rounded-lg border border-slate-200 transition-colors">
              👁️ Detail
            </Link>
            <button @click="toggleStatus(assignment)"
                    class="px-3 py-1.5 text-xs font-bold rounded-lg transition-colors"
                    :class="assignment.status === 'AKTIF' ? 'bg-red-500/20 text-red-400 hover:bg-red-500/30' : 'bg-green-500/20 text-green-400 hover:bg-green-500/30'">
              {{ assignment.status === 'AKTIF' ? '🔒 Tutup' : '🔓 Buka' }}
            </button>
            <button @click="confirmDelete(assignment)"
                    class="px-3 py-1.5 bg-rose-500/20 hover:bg-rose-500/30 text-rose-400 text-xs font-bold rounded-lg border border-rose-500/20 transition-colors">
              🗑️
            </button>
          </div>
        </div>
      </div>
    </div>

    <!-- Create/Edit Modal -->
    <Teleport to="body">
      <div v-if="showCreateModal || editingAssignment" class="fixed inset-0 z-50 flex items-center justify-center p-4" style="background: rgba(0,0,0,0.75); backdrop-filter: blur(8px);">
        <div class="w-full max-w-2xl rounded-2xl border border-slate-200 p-6 space-y-5 overflow-y-auto max-h-[90vh]" style="background: #f8fafc;">
          <div class="flex items-center justify-between">
            <h2 class="text-base font-black text-slate-900">{{ editingAssignment ? '✏️ Edit Tugas' : '➕ Buat Tugas Baru' }}</h2>
            <button @click="closeModal" class="text-slate-500 hover:text-slate-900 text-xl leading-none">✕</button>
          </div>

          <form @submit.prevent="saveAssignment" class="space-y-4">
            <div>
              <label class="block text-xs font-bold text-slate-600 mb-1">Judul Tugas *</label>
              <input v-model="form.judul" type="text" required
                     class="w-full bg-black/50 border border-slate-200 rounded-xl px-3 py-2.5 text-sm text-slate-900 outline-none focus:border-indigo-500"
                     placeholder="Contoh: Tugas Membuat Flowchart Algoritma Sorting">
            </div>

            <div>
              <label class="block text-xs font-bold text-slate-600 mb-1">Deskripsi</label>
              <textarea v-model="form.deskripsi" rows="3"
                        class="w-full bg-black/50 border border-slate-200 rounded-xl px-3 py-2.5 text-sm text-slate-900 outline-none focus:border-indigo-500 resize-none"
                        placeholder="Instruksi pengerjaan, kriteria penilaian, referensi, dll."></textarea>
            </div>

            <div class="grid grid-cols-2 gap-4">
              <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">Tipe *</label>
                <select v-model="form.tipe" required
                        class="w-full bg-black/50 border border-slate-200 rounded-xl px-3 py-2.5 text-sm text-slate-900 outline-none focus:border-indigo-500">
                  <option value="HARIAN">📝 Harian</option>
                  <option value="PROJECT">🏗️ Project</option>
                </select>
              </div>
              <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">Status *</label>
                <select v-model="form.status" required
                        class="w-full bg-black/50 border border-slate-200 rounded-xl px-3 py-2.5 text-sm text-slate-900 outline-none focus:border-indigo-500">
                  <option value="DRAFT">📝 Draft</option>
                  <option value="AKTIF">✅ Aktif</option>
                </select>
              </div>
            </div>

            <div class="grid grid-cols-2 gap-4">
              <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">Tanggal *</label>
                <input v-model="form.deadline_date" type="date" required
                       class="w-full bg-black/50 border border-slate-200 rounded-xl px-3 py-2.5 text-sm text-slate-900 outline-none focus:border-indigo-500">
              </div>
              <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">Waktu *</label>
                <input v-model="form.deadline_time" type="time" required
                       class="w-full bg-black/50 border border-slate-200 rounded-xl px-3 py-2.5 text-sm text-slate-900 outline-none focus:border-indigo-500">
              </div>
            </div>

            <div class="grid grid-cols-2 gap-4">
              <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">Max File (MB)</label>
                <input v-model.number="form.max_file_mb" type="number" min="1" max="100"
                       class="w-full bg-black/50 border border-slate-200 rounded-xl px-3 py-2.5 text-sm text-slate-900 outline-none focus:border-indigo-500">
              </div>
              <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">Ekstensi Diizinkan (pisah koma)</label>
                <input v-model="form.allowed_ext_str" type="text"
                       class="w-full bg-black/50 border border-slate-200 rounded-xl px-3 py-2.5 text-sm text-slate-900 outline-none focus:border-indigo-500"
                       placeholder="pdf, doc, docx, jpg, jpeg, png, xlsx, zip">
              </div>
            </div>

            <div class="flex gap-3 pt-4 border-t border-slate-200">
              <button type="button" @click="closeModal" class="flex-1 py-2.5 rounded-xl text-sm font-bold border border-slate-200 text-slate-600 hover:text-slate-900 hover:border-slate-200 transition-colors">
                Batal
              </button>
              <button type="submit" :disabled="saving" class="flex-1 py-2.5 rounded-xl text-sm font-bold text-white bg-indigo-600 hover:bg-indigo-500 transition-colors disabled:opacity-50">
                {{ saving ? '⏳ Menyimpan...' : (editingAssignment ? '💾 Update' : '🚀 Buat Tugas') }}
              </button>
            </div>
          </form>
        </div>
      </div>
    </Teleport>

    <!-- Delete Confirm Modal -->
    <Teleport to="body">
      <div v-if="deletingAssignment" class="fixed inset-0 z-50 flex items-center justify-center p-4" style="background: rgba(0,0,0,0.75); backdrop-filter: blur(8px);">
        <div class="w-full max-w-md rounded-2xl border border-slate-200 p-6 space-y-5" style="background: #f8fafc;">
          <h3 class="text-base font-bold text-slate-900">🗑️ Hapus Tugas?</h3>
          <p class="text-sm text-slate-600">Tugas "<strong>{{ deletingAssignment.judul }}</strong>" dan semua pengumpulan siswa akan dihapus permanen. Tindakan ini tidak bisa dibatalkan.</p>
          <div class="flex gap-3">
            <button @click="deletingAssignment = null" class="flex-1 py-2.5 rounded-xl text-sm font-bold border border-slate-200 text-slate-600 hover:text-slate-900 hover:border-slate-200 transition-colors">
              Batal
            </button>
            <button @click="executeDelete" class="flex-1 py-2.5 rounded-xl text-sm font-bold text-white bg-rose-600 hover:bg-rose-500 transition-colors">
              Ya, Hapus
            </button>
          </div>
        </div>
      </div>
    </Teleport>
  </div>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';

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
  status: 'DRAFT',
  deadline_date: '',
  deadline_time: '',
  max_file_mb: 20,
  allowed_ext_str: 'pdf, doc, docx, jpg, jpeg, png, xlsx, zip',
});

const page = usePage();

const openCreateModal = () => {
  editingAssignment.value = null;
  const tomorrow = new Date(Date.now() + 24 * 60 * 60 * 1000);
  form.value = {
    judul: '',
    deskripsi: '',
    tipe: 'HARIAN',
    status: 'DRAFT',
    deadline_date: tomorrow.toISOString().split('T')[0],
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
    deadline_date: deadlineDate ? deadlineDate.toISOString().split('T')[0] : '',
    deadline_time: deadlineDate ? deadlineDate.toTimeString().slice(0, 5) : '',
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
    ? `${form.value.deadline_date}T${form.value.deadline_time}:00`
    : null;

  const payload = {
    ...form.value,
    allowed_ext: form.value.allowed_ext_str.split(',').map(s => s.trim()).filter(Boolean),
    deadline: deadlineStr ? new Date(deadlineStr).toISOString() : null,
  };

  delete payload.deadline_date;
  delete payload.deadline_time;

  const url = editingAssignment.value
    ? `/guru/sesi-kbm/${props.session.id}/tugas/${editingAssignment.value.id_tugas}`
    : `/guru/sesi-kbm/${props.session.id}/tugas`;

  const method = editingAssignment.value ? 'put' : 'post';

  router[method](url, payload, {
    onSuccess: () => {
      closeModal();
      window.dispatchEvent(new CustomEvent('toast', {
        detail: { message: editingAssignment.value ? 'Tugas diperbarui.' : 'Tugas berhasil dibuat.', type: 'success' }
      }));
    },
    onError: () => {
      window.dispatchEvent(new CustomEvent('toast', {
        detail: { message: 'Gagal menyimpan tugas.', type: 'error' }
      }));
    },
    onFinish: () => saving.value = false,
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

const formatDateTimeForInput = (dt) => {
  const d = new Date(dt);
  const offset = d.getTimezoneOffset() * 60000;
  return new Date(d.getTime() - offset).toISOString().slice(0, 16);
};

onMounted(() => {
  // Expose openCreateModal to parent if needed
});
</script>
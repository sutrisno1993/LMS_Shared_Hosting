<template>
  <div class="space-y-5">
    <!-- Header -->
    <div class="flex items-start justify-between gap-4">
      <div class="flex-1">
        <div class="flex items-center gap-3 flex-wrap mb-2">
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
        </div>
        <h2 class="text-xl font-bold text-slate-900">{{ assignment.judul }}</h2>
        <p v-if="assignment.deskripsi" class="text-sm text-slate-600 mt-1">{{ assignment.deskripsi }}</p>
        <div class="flex flex-wrap items-center gap-4 mt-3 text-xs text-slate-500">
          <span>📅 Deadline: {{ formatDateTime(assignment.deadline) }}</span>
          <span>📁 Max: {{ assignment.max_file_mb }}MB</span>
          <span>📎 {{ assignment.allowed_ext?.join(', ') || '-' }}</span>
          <span v-if="stats" class="font-bold text-emerald-400">
            📥 {{ stats.sudah_kumpul }}/{{ stats.total_siswa }} ({{ stats.persentase_kumpul }}%)
            <span v-if="stats.rata_rata_nilai"> | 📊 Avg: {{ stats.rata_rata_nilai }}</span>
          </span>
        </div>
      </div>
      <div class="flex items-center gap-2 flex-shrink-0">
        <Link :href="`/guru/sesi-kbm/${session.id}/tugas`" class="px-3 py-1.5 bg-slate-100 hover:bg-slate-100 text-slate-700 text-xs font-bold rounded-lg border border-slate-200 transition-colors">
          ← Kembali
        </Link>
        <button @click="showEditModal = true" class="px-3 py-1.5 bg-indigo-500/20 hover:bg-indigo-500/30 text-indigo-400 text-xs font-bold rounded-lg border border-indigo-500/20 transition-colors">
          ✏️ Edit
        </button>
        <button @click="toggleStatus" class="px-3 py-1.5 text-xs font-bold rounded-lg transition-colors"
                :class="assignment.status === 'AKTIF' ? 'bg-red-500/20 text-red-400 hover:bg-red-500/30' : 'bg-green-500/20 text-green-400 hover:bg-green-500/30'">
          {{ assignment.status === 'AKTIF' ? '🔒 Tutup' : '🔓 Buka' }}
        </button>
      </div>
    </div>

    <!-- Students Table -->
    <div class="rounded-2xl border border-slate-200 overflow-hidden" style="background: var(--card)">
      <div class="px-5 py-4 border-b border-slate-200 flex items-center justify-between">
        <div>
          <div class="font-bold text-sm">Daftar Pengumpulan Siswa</div>
          <div class="text-xs text-slate-500">{{ session.kelas }} — {{ students.length }} siswa</div>
        </div>
      </div>

      <div class="overflow-x-auto">
        <table class="w-full">
          <thead>
            <tr class="text-left text-[10px] font-bold text-slate-500 uppercase tracking-wider bg-slate-100">
              <th class="px-4 py-3">No</th>
              <th class="px-4 py-3">Siswa</th>
              <th class="px-4 py-3">Status</th>
              <th class="px-4 py-3">File</th>
              <th class="px-4 py-3">Tgl Kumpul</th>
              <th class="px-4 py-3">Nilai</th>
              <th class="px-4 py-3">Feedback</th>
              <th class="px-4 py-3">Aksi</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="(s, idx) in students" :key="s.id" class="border-t border-slate-200 hover:bg-slate-100 transition-colors">
              <td class="px-4 py-3 text-sm text-slate-600">{{ idx + 1 }}</td>
              <td class="px-4 py-3">
                <div class="flex items-center gap-3">
                  <div class="w-8 h-8 rounded-lg flex items-center justify-center text-xs font-bold bg-slate-700 text-slate-700">
                    {{ s.nama.split(' ').map(w=>w[0]).slice(0,2).join('') }}
                  </div>
                  <div>
                    <div class="text-sm font-semibold text-slate-900">{{ s.nama }}</div>
                    <div class="text-[10px] text-slate-500 font-mono">{{ s.nis }}</div>
                  </div>
                </div>
              </td>
              <td class="px-4 py-3">
                <span v-if="!s.submission" class="px-2 py-1 rounded text-[10px] font-bold bg-red-500/20 text-red-400 border border-red-500/30">
                  BELUM KUMPUL
                </span>
                <span v-else :class="[
                      s.submission.status === 'TERKIRIM' && 'bg-amber-500/20 text-amber-400 border border-amber-500/30',
                      s.submission.status === 'DINILAI' && 'bg-green-500/20 text-green-400 border border-green-500/30',
                      s.submission.status === 'DITOLAK' && 'bg-rose-500/20 text-rose-400 border border-rose-500/30',
                    ]" class="px-2 py-1 rounded text-[10px] font-bold">
                  {{ s.submission.status }}
                </span>
              </td>
              <td class="px-4 py-3">
                <div v-if="s.submission" class="flex items-center gap-2">
                  <span class="text-xs">{{ s.submission.file_icon }}</span>
                  <span class="text-xs text-slate-700 truncate max-w-[150px]">{{ s.submission.file_name }}</span>
                  <span class="text-[10px] text-slate-500">({{ formatFileSize(s.submission.file_size) }})</span>
                </div>
                <span v-else class="text-slate-500 text-xs">-</span>
              </td>
              <td class="px-4 py-3 text-xs text-slate-600">
                {{ s.submission ? formatDateTime(s.submission.submitted_at) : '-' }}
              </td>
              <td class="px-4 py-3">
                <div v-if="s.submission && s.submission.status === 'DINILAI'" class="flex items-center gap-2">
                  <span class="font-bold text-lg" :class="s.submission.nilai >= 75 ? 'text-green-400' : 'text-red-400'">{{ s.submission.nilai }}</span>
                  <span class="text-[10px] text-slate-500">/100</span>
                </div>
                <span v-else-if="s.submission" class="text-slate-500 text-xs">Belum dinilai</span>
                <span v-else class="text-slate-500 text-xs">-</span>
              </td>
              <td class="px-4 py-3">
                <span v-if="s.submission && s.submission.feedback" class="text-xs text-slate-600 line-clamp-1 max-w-[120px] block">{{ s.submission.feedback }}</span>
                <span v-else class="text-slate-500 text-xs">-</span>
              </td>
              <td class="px-4 py-3">
                <div v-if="s.submission" class="flex items-center gap-1">
                  <!-- View File -->
                  <a v-if="s.submission.is_image" :href="s.submission.file_path" target="_blank"
                     class="px-2 py-1 bg-slate-100 hover:bg-slate-100 text-slate-700 hover:text-slate-900 text-[10px] font-bold rounded border border-slate-200 transition-colors">
                    👁️ Lihat
                  </a>
                  <a v-else-if="s.submission.is_pdf" :href="s.submission.file_path" target="_blank"
                     class="px-2 py-1 bg-slate-100 hover:bg-slate-100 text-slate-700 hover:text-slate-900 text-[10px] font-bold rounded border border-slate-200 transition-colors">
                    📄 Buka PDF
                  </a>
                  <a v-else :href="s.submission.file_path" download
                     class="px-2 py-1 bg-slate-100 hover:bg-slate-100 text-slate-700 hover:text-slate-900 text-[10px] font-bold rounded border border-slate-200 transition-colors">
                    ⬇️ Unduh
                  </a>

                  <!-- Grade Button / Edit Grade -->
                  <button v-if="s.submission.status === 'TERKIRIM'"
                          @click="openGradeModal(s)"
                          class="px-2 py-1 bg-green-500/20 hover:bg-green-500/30 text-green-400 text-[10px] font-bold rounded border border-green-500/20 transition-colors">
                    ✏️ Nilai
                  </button>
                  <button v-else-if="s.submission.status === 'DINILAI'"
                          @click="openGradeModal(s)"
                          class="px-2 py-1 bg-blue-500/20 hover:bg-blue-500/30 text-blue-400 text-[10px] font-bold rounded border border-blue-500/20 transition-colors">
                    ✏️ Ubah
                  </button>
                  <button v-else-if="s.submission.status === 'DITOLAK'"
                          @click="openGradeModal(s)"
                          class="px-2 py-1 bg-rose-500/20 hover:bg-rose-500/30 text-rose-400 text-[10px] font-bold rounded border border-rose-500/20 transition-colors">
                    🔄 Nilai
                  </button>
                </div>
                <span v-else class="text-slate-500 text-xs">-</span>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    <!-- Grade Modal -->
    <Teleport to="body">
      <div v-if="gradingStudent" class="fixed inset-0 z-50 flex items-center justify-center p-4" style="background: rgba(0,0,0,0.75); backdrop-filter: blur(8px);">
        <div class="w-full max-w-md rounded-2xl border border-slate-200 p-6 space-y-5" style="background: #f8fafc;">
          <div class="flex items-center justify-between">
            <h3 class="text-base font-bold text-slate-900">✏️ Nilai Tugas</h3>
            <button @click="gradingStudent = null" class="text-slate-500 hover:text-slate-900 text-xl leading-none">✕</button>
          </div>

          <div class="text-sm text-slate-600">
            Siswa: <strong class="text-slate-900">{{ gradingStudent.nama }}</strong> ({{ gradingStudent.nis }})
          </div>
          <div v-if="gradingStudent.submission" class="text-xs text-slate-500">
            File: {{ gradingStudent.submission.file_name }} • {{ formatDateTime(gradingStudent.submission.submitted_at) }}
          </div>

          <form @submit.prevent="saveGrade" class="space-y-4">
            <div>
              <label class="block text-xs font-bold text-slate-600 mb-1">Nilai (0-100) *</label>
              <input v-model.number="gradeForm.nilai" type="number" min="0" max="100" required
                     class="w-full bg-black/50 border border-slate-200 rounded-xl px-3 py-2.5 text-sm text-slate-900 outline-none focus:border-indigo-500">
            </div>

            <div>
              <label class="block text-xs font-bold text-slate-600 mb-1">Feedback</label>
              <textarea v-model="gradeForm.feedback" rows="3"
                        class="w-full bg-black/50 border border-slate-200 rounded-xl px-3 py-2.5 text-sm text-slate-900 outline-none focus:border-indigo-500 resize-none"
                        placeholder="Catatan untuk siswa..."></textarea>
            </div>

            <div class="flex gap-3 pt-2">
              <button type="button" @click="gradingStudent = null" class="flex-1 py-2.5 rounded-xl text-sm font-bold border border-slate-200 text-slate-600 hover:text-slate-900 hover:border-slate-200 transition-colors">
                Batal
              </button>
              <button type="submit" :disabled="savingGrade" class="flex-1 py-2.5 rounded-xl text-sm font-bold text-white bg-green-600 hover:bg-green-500 transition-colors disabled:opacity-50">
                {{ savingGrade ? '⏳ Menyimpan...' : '💾 Simpan Nilai' }}
              </button>
            </div>
          </form>
        </div>
      </div>
    </Teleport>

    <!-- Edit Modal (reuse Index form) -->
    <Teleport to="body">
      <div v-if="showEditModal" class="fixed inset-0 z-50 flex items-center justify-center p-4" style="background: rgba(0,0,0,0.75); backdrop-filter: blur(8px);">
        <div class="w-full max-w-2xl rounded-2xl border border-slate-200 p-6 space-y-5 overflow-y-auto max-h-[90vh]" style="background: #f8fafc;">
          <div class="flex items-center justify-between">
            <h2 class="text-base font-black text-slate-900">✏️ Edit Tugas</h2>
            <button @click="showEditModal = false" class="text-slate-500 hover:text-slate-900 text-xl leading-none">✕</button>
          </div>

          <form @submit.prevent="saveEdit" class="space-y-4">
            <div>
              <label class="block text-xs font-bold text-slate-600 mb-1">Judul Tugas *</label>
              <input v-model="editForm.judul" type="text" required
                     class="w-full bg-black/50 border border-slate-200 rounded-xl px-3 py-2.5 text-sm text-slate-900 outline-none focus:border-indigo-500">
            </div>
            <div>
              <label class="block text-xs font-bold text-slate-600 mb-1">Deskripsi</label>
              <textarea v-model="editForm.deskripsi" rows="3"
                        class="w-full bg-black/50 border border-slate-200 rounded-xl px-3 py-2.5 text-sm text-slate-900 outline-none focus:border-indigo-500 resize-none"></textarea>
            </div>
            <div class="grid grid-cols-2 gap-4">
              <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">Tipe *</label>
                <select v-model="editForm.tipe" required
                        class="w-full bg-black/50 border border-slate-200 rounded-xl px-3 py-2.5 text-sm text-slate-900 outline-none focus:border-indigo-500">
                  <option value="HARIAN">📝 Harian</option>
                  <option value="PROJECT">🏗️ Project</option>
                </select>
              </div>
              <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">Status *</label>
                <select v-model="editForm.status" required
                        class="w-full bg-black/50 border border-slate-200 rounded-xl px-3 py-2.5 text-sm text-slate-900 outline-none focus:border-indigo-500">
                  <option value="DRAFT">📝 Draft</option>
                  <option value="AKTIF">✅ Aktif</option>
                  <option value="SELESAI">✅ Selesai</option>
                  <option value="DITUTUP">🔒 Ditutup</option>
                </select>
              </div>
            </div>
            <div class="grid grid-cols-2 gap-4">
              <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">Tanggal *</label>
                <input v-model="editForm.deadline_date" type="date" required
                       class="w-full bg-black/50 border border-slate-200 rounded-xl px-3 py-2.5 text-sm text-slate-900 outline-none focus:border-indigo-500">
              </div>
              <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">Waktu *</label>
                <input v-model="editForm.deadline_time" type="time" required
                       class="w-full bg-black/50 border border-slate-200 rounded-xl px-3 py-2.5 text-sm text-slate-900 outline-none focus:border-indigo-500">
              </div>
            </div>
            <div class="grid grid-cols-2 gap-4">
              <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">Max File (MB)</label>
                <input v-model.number="editForm.max_file_mb" type="number" min="1" max="100"
                       class="w-full bg-black/50 border border-slate-200 rounded-xl px-3 py-2.5 text-sm text-slate-900 outline-none focus:border-indigo-500">
              </div>
              <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">Ekstensi Diizinkan</label>
                <input v-model="editForm.allowed_ext_str" type="text"
                       class="w-full bg-black/50 border border-slate-200 rounded-xl px-3 py-2.5 text-sm text-slate-900 outline-none focus:border-indigo-500">
              </div>
            </div>
            <div class="flex gap-3 pt-4 border-t border-slate-200">
              <button type="button" @click="showEditModal = false" class="flex-1 py-2.5 rounded-xl text-sm font-bold border border-slate-200 text-slate-600 hover:text-slate-900 hover:border-slate-200 transition-colors">
                Batal
              </button>
              <button type="submit" :disabled="savingEdit" class="flex-1 py-2.5 rounded-xl text-sm font-bold text-white bg-indigo-600 hover:bg-indigo-500 transition-colors disabled:opacity-50">
                {{ savingEdit ? '⏳ Menyimpan...' : '💾 Update Tugas' }}
              </button>
            </div>
          </form>
        </div>
      </div>
    </Teleport>
  </div>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue';
import { Link, router } from '@inertiajs/vue3';

const props = defineProps({
  session: Object,
  assignment: Object,
  students: Array,
  stats: Object,
});

const gradingStudent = ref(null);
const savingGrade = ref(false);
const gradeForm = ref({ nilai: 0, feedback: '' });

const showEditModal = ref(false);
const savingEdit = ref(false);
const editForm = ref({});

const openGradeModal = (student) => {
  gradingStudent.value = student;
  gradeForm.value = {
    nilai: student.submission?.nilai || 0,
    feedback: student.submission?.feedback || '',
  };
};

const saveGrade = () => {
  if (!gradingStudent.value?.submission) return;
  savingGrade.value = true;
  router.post(
    `/guru/sesi-kbm/${props.session.id}/tugas/${props.assignment.id_tugas}/submissions/${gradingStudent.value.submission.id_pengumpulan}/grade`,
    gradeForm.value,
    {
      onSuccess: () => {
        gradingStudent.value = null;
        window.dispatchEvent(new CustomEvent('toast', {
          detail: { message: 'Nilai berhasil disimpan.', type: 'success' }
        }));
      },
      onError: () => {
        window.dispatchEvent(new CustomEvent('toast', {
          detail: { message: 'Gagal menyimpan nilai.', type: 'error' }
        }));
      },
      onFinish: () => savingGrade.value = false,
    }
  );
};

const saveEdit = () => {
  savingEdit.value = true;
  const deadlineStr = editForm.value.deadline_date && editForm.value.deadline_time
    ? `${editForm.value.deadline_date}T${editForm.value.deadline_time}:00`
    : null;

  const payload = {
    ...editForm.value,
    allowed_ext: editForm.value.allowed_ext_str.split(',').map(s => s.trim()).filter(Boolean),
    deadline: deadlineStr ? new Date(deadlineStr).toISOString() : null,
  };

  delete payload.deadline_date;
  delete payload.deadline_time;

  router.put(
    `/guru/sesi-kbm/${props.session.id}/tugas/${props.assignment.id_tugas}`,
    payload,
    {
      onSuccess: () => {
        showEditModal.value = false;
        window.dispatchEvent(new CustomEvent('toast', {
          detail: { message: 'Tugas diperbarui.', type: 'success' }
        }));
      },
      onFinish: () => savingEdit.value = false,
    }
  );
};

const toggleStatus = () => {
  router.post(`/guru/sesi-kbm/${props.session.id}/tugas/${props.assignment.id_tugas}/toggle`, {}, {
    onSuccess: () => {
      window.dispatchEvent(new CustomEvent('toast', {
        detail: { message: `Status diubah.`, type: 'success' }
      }));
    },
  });
};

const formatDateTime = (dt) => {
  if (!dt) return '-';
  const d = new Date(dt);
  return d.toLocaleDateString('id-ID', { weekday: 'short', day: '2-digit', month: 'short', year: 'numeric' }) + ' ' + d.toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' });
};

const formatFileSize = (bytes) => {
  if (!bytes) return '0 B';
  const k = 1024;
  const sizes = ['B', 'KB', 'MB', 'GB'];
  const i = Math.floor(Math.log(bytes) / Math.log(k));
  return parseFloat((bytes / Math.pow(k, i)).toFixed(1)) + ' ' + sizes[i];
};

onMounted(() => {
  const deadlineDate = props.assignment.deadline ? new Date(props.assignment.deadline) : null;
  editForm.value = {
    judul: props.assignment.judul,
    deskripsi: props.assignment.deskripsi || '',
    tipe: props.assignment.tipe,
    status: props.assignment.status,
    deadline_date: deadlineDate ? deadlineDate.toISOString().split('T')[0] : '',
    deadline_time: deadlineDate ? deadlineDate.toTimeString().slice(0, 5) : '',
    max_file_mb: props.assignment.max_file_mb,
    allowed_ext_str: props.assignment.allowed_ext?.join(', ') || '',
  };
});
</script>
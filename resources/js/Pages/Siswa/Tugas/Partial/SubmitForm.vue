<template>
  <form @submit.prevent="submitForm" class="space-y-4">
    <!-- Mode Jawaban Teks / Tautan -->
    <div v-if="isTeksTautan" class="space-y-3">
      <div>
        <label class="block text-xs font-bold text-slate-600 mb-1">Jawaban Teks / Uraian</label>
        <textarea
          v-model="form.jawaban_teks"
          rows="4"
          maxlength="5000"
          placeholder="Tuliskan jawaban atau laporan pengerjaan Anda di sini..."
          class="w-full bg-slate-100 border border-slate-200 rounded-xl px-3.5 py-2.5 text-sm text-slate-900 outline-none focus:border-indigo-500"
        ></textarea>
      </div>
      <div>
        <label class="block text-xs font-bold text-slate-600 mb-1">Tautan URL Proyek / Dokumen (Opsional)</label>
        <input
          v-model="form.tautan_url"
          type="url"
          placeholder="https://drive.google.com/... atau https://github.com/..."
          class="w-full bg-slate-100 border border-slate-200 rounded-xl px-3.5 py-2.5 text-sm text-slate-900 outline-none focus:border-indigo-500"
        />
      </div>
    </div>

    <!-- Input Berkas -->
    <div>
      <label class="block text-xs font-bold text-slate-600 mb-1">
        {{ isTeksTautan ? 'Lampiran Berkas Pendukung (Opsional)' : 'Pilih Berkas Tugas *' }}
        {{ isResubmit ? '(mengganti berkas lama)' : '' }}
      </label>
      <input
        ref="fileInput"
        type="file"
        @change="onFileSelect"
        :accept="acceptAttr"
        class="w-full bg-slate-100 border border-slate-200 rounded-xl px-3 py-2 text-sm text-slate-900 outline-none focus:border-indigo-500 file:mr-4 file:py-1.5 file:px-3.5 file:rounded-lg file:border-0 file:bg-indigo-600 file:text-white file:font-bold file:text-xs hover:file:bg-indigo-500 cursor-pointer"
      />

      <div v-if="selectedFile" class="mt-2 flex items-center gap-3 p-2.5 rounded-xl bg-emerald-500/10 border border-emerald-500/20">
        <span class="text-xl">{{ fileIcon }}</span>
        <div class="flex-1 min-w-0">
          <div class="text-xs font-bold text-emerald-500 truncate">{{ selectedFile.name }}</div>
          <div class="text-[10px] text-slate-500">{{ formatFileSize(selectedFile.size) }}</div>
        </div>
        <button type="button" @click="clearFile" class="text-rose-500 hover:text-rose-400 text-sm font-bold cursor-pointer">✕</button>
      </div>

      <p v-if="!selectedFile" class="text-[11px] text-slate-500 mt-1">
        Format diizinkan: {{ allowedExtensions.join(', ') }} • Maksimal {{ maxFileSizeMB }}MB
      </p>
      <p v-if="fileError" class="text-xs text-rose-500 font-semibold mt-1">{{ fileError }}</p>
      <p v-if="form.errors.file" class="text-xs text-rose-500 font-semibold mt-1">{{ form.errors.file }}</p>
    </div>

    <div>
      <label class="block text-xs font-bold text-slate-600 mb-1">Catatan Tambahan untuk Guru (Opsional)</label>
      <textarea
        v-model="form.catatan"
        rows="2"
        maxlength="500"
        class="w-full bg-slate-100 border border-slate-200 rounded-xl px-3 py-2 text-sm text-slate-900 outline-none focus:border-indigo-500 resize-none"
        placeholder="Catatan pengerjaan..."
      ></textarea>
      <div class="text-right text-[10px] text-slate-500 mt-0.5">{{ form.catatan.length }}/500</div>
    </div>

    <div class="flex gap-3 pt-1">
      <button
        type="submit"
        :disabled="form.processing || !canPressSubmit"
        class="w-full py-3 rounded-xl text-sm font-bold text-white bg-emerald-600 hover:bg-emerald-500 transition-colors disabled:opacity-50 disabled:cursor-not-allowed flex items-center justify-center gap-2 cursor-pointer"
      >
        <span v-if="form.processing" class="w-4 h-4 rounded-full border-2 border-white/40 border-t-white animate-spin"></span>
        {{ isResubmit ? '🔄 Kumpulkan Ulang Perbaikan' : '📤 Kumpulkan Tugas Sekarang' }}
      </button>
    </div>
  </form>
</template>

<script setup>
import { ref, computed } from 'vue';
import { useForm } from '@inertiajs/vue3';

const props = defineProps({
  assignment: { type: Object, required: true },
  isResubmit: { type: Boolean, default: false },
});

const emit = defineEmits(['submitted']);

const fileInput = ref(null);
const selectedFile = ref(null);
const fileError = ref('');

const isTeksTautan = computed(() => props.assignment?.bentuk_bukti === 'TEKS_TAUTAN');
const maxFileSizeMB = computed(() => props.assignment?.max_file_mb || 20);
const maxFileSize = computed(() => maxFileSizeMB.value * 1024 * 1024);
const allowedExtensions = computed(() => (props.assignment?.allowed_ext || ['pdf', 'doc', 'docx', 'jpg', 'jpeg', 'png', 'xlsx', 'zip']).map(e => String(e).toLowerCase()));
const acceptAttr = computed(() => allowedExtensions.value.map(e => `.${e}`).join(','));

const form = useForm({
  file: null,
  jawaban_teks: '',
  tautan_url: '',
  catatan: '',
});

const canPressSubmit = computed(() => {
  if (isTeksTautan.value) {
    return Boolean(form.jawaban_teks.trim() || form.tautan_url.trim() || selectedFile.value);
  }
  return Boolean(selectedFile.value);
});

const fileIcon = computed(() => {
  if (!selectedFile.value) return '📎';
  const ext = selectedFile.value.name.split('.').pop()?.toLowerCase();
  return ({
    pdf: '📄',
    doc: '📝', docx: '📝',
    xls: '📊', xlsx: '📊',
    zip: '📦', rar: '📦',
    jpg: '🖼️', jpeg: '🖼️', png: '🖼️', gif: '🖼️', webp: '🖼️',
  })[ext] || '📎';
});

const onFileSelect = (e) => {
  const file = e.target.files?.[0];
  if (!file) return;

  fileError.value = '';
  const ext = file.name.split('.').pop()?.toLowerCase();
  if (!ext || !allowedExtensions.value.includes(ext)) {
    fileError.value = `Ekstensi .${ext || '?'} tidak diizinkan. Gunakan: ${allowedExtensions.value.join(', ')}`;
    e.target.value = '';
    return;
  }

  if (file.size > maxFileSize.value) {
    fileError.value = `Ukuran berkas (${formatFileSize(file.size)}) melebihi batas maksimal ${maxFileSizeMB.value}MB.`;
    e.target.value = '';
    return;
  }

  selectedFile.value = file;
  form.file = file;
};

const clearFile = () => {
  selectedFile.value = null;
  form.file = null;
  fileError.value = '';
  if (fileInput.value) fileInput.value.value = '';
};

const submitForm = () => {
  if (!canPressSubmit.value) return;
  form.post(`/siswa/tugas/${props.assignment.id_tugas}/submit`, {
    forceFormData: true,
    preserveScroll: true,
    onSuccess: () => {
      clearFile();
      emit('submitted');
    },
  });
};

const formatFileSize = (bytes) => {
  if (!bytes) return '0 B';
  const k = 1024;
  const sizes = ['B', 'KB', 'MB', 'GB'];
  const i = Math.floor(Math.log(bytes) / Math.log(k));
  return parseFloat((bytes / Math.pow(k, i)).toFixed(1)) + ' ' + sizes[i];
};
</script>

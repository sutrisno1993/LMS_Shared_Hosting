<template>
  <form @submit.prevent="submitForm" class="space-y-4" enctype="multipart/form-data">
    <div>
      <label class="block text-xs font-bold text-slate-600 mb-1">
        Pilih File * {{ isResubmit ? '(akan mengganti file lama)' : '' }}
      </label>
      <div class="relative">
        <input ref="fileInput" type="file" @change="onFileSelect"
               :accept="allowedExtensions.join(',')"
               :max-file-size="maxFileSize"
               class="w-full bg-black/50 border border-slate-200 rounded-xl px-3 py-2.5 text-sm text-white outline-none focus:border-indigo-500 file:mr-4 file:py-2 file:px-4 file:rounded-lg file:border-0 file:bg-indigo-600 file:text-white file:font-bold file:text-xs hover:file:bg-indigo-500 cursor-pointer"
               style="color-scheme: dark;">
      </div>
      <div v-if="selectedFile" class="mt-2 flex items-center gap-3 p-2 rounded-lg bg-green-500/10 border border-green-500/20">
        <span class="text-xl">{{ fileIcon }}</span>
        <div class="flex-1 min-w-0">
          <div class="text-sm font-semibold text-green-400 truncate">{{ selectedFile.name }}</div>
          <div class="text-[10px] text-slate-500">{{ formatFileSize(selectedFile.size) }} • {{ selectedFile.type || 'unknown' }}</div>
        </div>
        <button type="button" @click="clearFile" class="text-rose-400 hover:text-rose-300 text-sm">✕</button>
      </div>
      <p v-if="!selectedFile" class="text-[10px] text-slate-500 mt-1">
        Ekstensi diizinkan: {{ allowedExtensions.join(', ') }} • Max: {{ maxFileSizeMB }}MB
      </p>
      <p v-if="fileError" class="text-[10px] text-rose-400 mt-1">{{ fileError }}</p>
    </div>

    <div>
      <label class="block text-xs font-bold text-slate-600 mb-1">Catatan (opsional)</label>
      <textarea v-model="catatan" rows="2" maxlength="500"
                class="w-full bg-black/50 border border-slate-200 rounded-xl px-3 py-2.5 text-sm text-slate-900 outline-none focus:border-indigo-500 resize-none"
                placeholder="Catatan tambahan untuk guru..."></textarea>
      <div class="text-right text-[10px] text-slate-500 mt-1">{{ catatan.length }}/500</div>
    </div>

    <div class="flex gap-3 pt-2">
      <button type="button" @click="$emit('cancel')" class="flex-1 py-2.5 rounded-xl text-sm font-bold border border-slate-200 text-slate-600 hover:text-slate-900 hover:border-slate-200 transition-colors">
        Batal
      </button>
      <button type="submit" :disabled="submitting || !selectedFile"
              class="flex-1 py-2.5 rounded-xl text-sm font-bold text-white bg-green-600 hover:bg-green-500 transition-colors disabled:opacity-50 disabled:cursor-not-allowed flex items-center justify-center gap-2">
        <span v-if="submitting" class="w-4 h-4 rounded-full border-2 border-slate-200 border-t-white animate-spin"></span>
        {{ isResubmit ? '🔄 Kumpulkan Ulang' : '📤 Kumpulkan Tugas' }}
      </button>
    </div>
  </form>
</template>

<script setup>
import { ref, computed, watch } from 'vue';

const props = defineProps({
  assignment: Object,
  isResubmit: Boolean,
});

const emit = defineEmits(['submitted', 'cancel']);

const selectedFile = ref(null);
const catatan = ref('');
const submitting = ref(false);
const fileError = ref('');

const maxFileSizeMB = computed(() => props.assignment.max_file_mb || 20);
const maxFileSize = computed(() => maxFileSizeMB.value * 1024 * 1024);
const allowedExtensions = computed(() => props.assignment.allowed_ext || ['pdf', 'doc', 'docx', 'jpg', 'jpeg', 'png', 'xlsx', 'zip']);

const fileIcon = computed(() => {
  if (!selectedFile.value) return '📎';
  const ext = selectedFile.value.name.split('.').pop()?.toLowerCase();
  const iconMap = {
    pdf: '📄',
    doc: '📝', docx: '📝',
    xls: '📊', xlsx: '📊',
    zip: '📦', rar: '📦',
    jpg: '🖼️', jpeg: '🖼️', png: '🖼️', gif: '🖼️', webp: '🖼️',
  };
  return iconMap[ext] || '📎';
});

const onFileSelect = (e) => {
  const file = e.target.files[0];
  if (!file) return;

  fileError.value = '';

  // Check extension
  const ext = file.name.split('.').pop()?.toLowerCase();
  if (!allowedExtensions.value.includes(ext)) {
    fileError.value = `Ekstensi .${ext} tidak diizinkan. Diizinkan: ${allowedExtensions.value.join(', ')}`;
    e.target.value = '';
    return;
  }

  // Check size
  if (file.size > maxFileSize.value) {
    fileError.value = `File terlalu besar (${formatFileSize(file.size)}). Maksimal ${maxFileSizeMB.value}MB.`;
    e.target.value = '';
    return;
  }

  selectedFile.value = file;
};

const clearFile = () => {
  selectedFile.value = null;
  fileError.value = '';
  if (fileInput.value) fileInput.value.value = '';
};

const submitForm = async () => {
  if (!selectedFile.value) return;
  submitting.value = true;
  fileError.value = '';

  const formData = new FormData();
  formData.append('file', selectedFile.value);
  formData.append('catatan', catatan.value);

  try {
    const url = `/siswa/tugas/${props.assignment.id_tugas}/submit`;
    const response = await fetch(url, {
      method: 'POST',
      headers: {
        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
        'X-Requested-With': 'XMLHttpRequest',
        'Accept': 'application/json',
      },
      body: formData,
    });

    const data = await response.json();

    if (response.ok) {
      window.dispatchEvent(new CustomEvent('toast', {
        detail: { message: 'Tugas berhasil dikumpulkan!', type: 'success' }
      }));
      emit('submitted');
    } else {
      throw new Error(data.message || 'Gagal mengumpulkan tugas');
    }
  } catch (err) {
    console.error(err);
    window.dispatchEvent(new CustomEvent('toast', {
      detail: { message: err.message || 'Gagal mengumpulkan tugas. Coba lagi.', type: 'error' }
    }));
  } finally {
    submitting.value = false;
  }
};

const formatFileSize = (bytes) => {
  if (!bytes) return '0 B';
  const k = 1024;
  const sizes = ['B', 'KB', 'MB', 'GB'];
  const i = Math.floor(Math.log(bytes) / Math.log(k));
  return parseFloat((bytes / Math.pow(k, i)).toFixed(1)) + ' ' + sizes[i];
};
</script>
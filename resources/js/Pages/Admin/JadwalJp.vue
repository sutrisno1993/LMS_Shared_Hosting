<template>
  <Head title="Manajemen Jadwal JP" />

  <AppLayout
    title="Jadwal Jam Pelajaran (JP)"
    subtitle="Tambah, edit, atau hapus slot waktu belajar & istirahat untuk semua shift"
  >
    <template #topbar-actions>
      <button
        @click="openAddSlotModal"
        class="px-4 py-2 text-xs font-bold rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white transition-colors flex items-center gap-1.5"
      >
        <span>➕</span> Tambah Slot JP
      </button>
      <button
        @click="saveChanges"
        :disabled="isSaving"
        class="px-4 py-2 text-xs font-bold rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white transition-colors flex items-center gap-2 disabled:opacity-50"
      >
        <span v-if="isSaving" class="w-4 h-4 rounded-full border-2 border-slate-200 border-t-white animate-spin"></span>
        <span v-else>💾</span>
        {{ isSaving ? 'Menyimpan...' : 'Simpan Perubahan Jam' }}
      </button>
    </template>

    <!-- ALERT NOTIFICATION -->
    <transition name="fade">
      <div v-if="successMessage" class="mb-6 p-4 rounded-xl border border-green-500/20 bg-green-500/10 text-green-400 text-sm flex items-center gap-3">
        <span>✅</span> {{ successMessage }}
      </div>
    </transition>
    <transition name="fade">
      <div v-if="errorMessage" class="mb-6 p-4 rounded-xl border border-red-500/20 bg-red-500/10 text-red-400 text-sm flex items-center gap-3">
        <span>⚠️</span> {{ errorMessage }}
      </div>
    </transition>

    <!-- SHIFT TABS -->
    <div class="flex items-center gap-2 mb-6">
      <button
        v-for="shift in ['PAGI', 'SIANG']"
        :key="shift"
        @click="activeShift = shift"
        class="px-5 py-2.5 rounded-xl text-sm font-bold transition-all"
        :class="activeShift === shift
          ? 'bg-indigo-500 text-white shadow-lg shadow-indigo-500/20'
          : 'bg-slate-100 text-slate-600 hover:bg-slate-100 hover:text-slate-900'"
      >
        Shift {{ shift }}
      </button>
    </div>

    <div v-if="!schedules[activeShift] || Object.keys(schedules[activeShift]).length === 0" class="rounded-2xl border border-slate-200 p-10 text-center text-slate-600" style="background: var(--card)">
      <div class="text-3xl mb-3">⏰</div>
      <div class="font-bold text-slate-900 mb-1">Belum ada slot JP untuk Shift {{ activeShift }}</div>
      <div class="text-xs mb-4">Klik "Tambah Slot JP" di pojok kanan atas untuk membuat jam pelajaran baru.</div>
    </div>

    <!-- MAIN GRID CARDS PER DAY -->
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6 mb-10">
      <div
        v-for="(daySchedules, hari) in schedules[activeShift]"
        :key="hari"
        class="rounded-2xl border border-slate-200 overflow-hidden flex flex-col relative group"
        style="background: var(--card)"
      >
        <div class="px-5 py-4 border-b border-slate-200 flex items-center justify-between bg-slate-100 group-hover:bg-slate-100 transition-colors">
          <div class="font-bold tracking-wider text-sm">{{ hari }}</div>
          <div class="text-[10px] uppercase font-semibold text-slate-500 tracking-widest px-2 py-1 rounded bg-black/20">
            {{ daySchedules.length }} Sesi
          </div>
        </div>

        <div class="flex-1 p-2">
          <table class="w-full text-left border-collapse">
            <thead>
              <tr>
                <th class="px-2 py-2 text-[10px] font-semibold text-slate-600 uppercase">Jam Ke-</th>
                <th class="px-2 py-2 text-[10px] font-semibold text-slate-600 uppercase">Mulai</th>
                <th class="px-2 py-2 text-[10px] font-semibold text-slate-600 uppercase">Selesai</th>
                <th class="px-2 py-2 text-[10px] font-semibold text-slate-600 uppercase text-right">Hapus</th>
              </tr>
            </thead>
            <tbody>
              <tr
                v-for="item in daySchedules"
                :key="item.id"
                class="group/row hover:bg-slate-100 transition-colors rounded-lg"
                :class="{'opacity-80': !item.is_kbm}"
              >
                <td class="px-2 py-1.5">
                  <div v-if="item.is_kbm" class="w-6 h-6 rounded bg-indigo-500/10 text-indigo-400 flex items-center justify-center text-xs font-bold">
                    {{ item.jam_ke }}
                  </div>
                  <div v-else class="text-[11px] font-semibold text-orange-400 flex items-center gap-1">
                    ☕ {{ item.keterangan || 'Istirahat' }}
                  </div>
                </td>
                <td class="px-2 py-1.5">
                  <input
                    v-if="formData[item.id]"
                    type="text"
                    maxlength="5"
                    placeholder="HH:MM"
                    v-model="formData[item.id].waktu_mulai"
                    @change="markDirty(item.id)"
                    class="bg-black/20 border border-slate-200 rounded-md px-2 py-1 text-xs font-mono text-slate-700 focus:outline-none focus:border-indigo-500 w-16 text-center"
                    :class="{'border-yellow-500/50 text-yellow-300': isDirty(item.id)}"
                  />
                </td>
                <td class="px-2 py-1.5">
                  <input
                    v-if="formData[item.id]"
                    type="text"
                    maxlength="5"
                    placeholder="HH:MM"
                    v-model="formData[item.id].waktu_selesai"
                    @change="markDirty(item.id)"
                    class="bg-black/20 border border-slate-200 rounded-md px-2 py-1 text-xs font-mono text-slate-700 focus:outline-none focus:border-indigo-500 w-16 text-center"
                    :class="{'border-yellow-500/50 text-yellow-300': isDirty(item.id)}"
                  />
                </td>
                <td class="px-2 py-1.5 text-right">
                  <button
                    @click="deleteSlot(item)"
                    class="p-1 text-rose-400/70 hover:text-rose-400 hover:bg-rose-500/10 rounded transition-colors text-xs"
                    title="Hapus slot ini"
                  >
                    🗑️
                  </button>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <!-- MODAL TAMBAH SLOT JP -->
    <div v-if="showAddModal" class="fixed inset-0 z-[100] bg-black/70 backdrop-blur-sm flex items-center justify-center p-4">
      <div class="bg-[#f1f5f9] border border-slate-200 rounded-2xl w-full max-w-md overflow-hidden shadow-2xl">
        <div class="px-6 py-4 border-b border-slate-200 bg-emerald-600/20 flex items-center justify-between">
          <h3 class="font-black text-base text-slate-900">➕ Tambah Slot Jam Pelajaran</h3>
          <button @click="showAddModal = false" class="text-slate-600 hover:text-slate-900 text-xl font-bold">×</button>
        </div>

        <form @submit.prevent="submitNewSlot" class="p-6 space-y-4">
          <div class="grid grid-cols-2 gap-4">
            <div>
              <label class="block text-[11px] uppercase font-bold text-slate-600 mb-1.5">Shift</label>
              <select v-model="newSlotForm.shift" class="w-full bg-[#f8fafc] border border-slate-200 rounded-xl px-3 py-2 text-sm text-slate-900">
                <option value="PAGI">PAGI</option>
                <option value="SIANG">SIANG</option>
              </select>
            </div>
            <div>
              <label class="block text-[11px] uppercase font-bold text-slate-600 mb-1.5">Hari</label>
              <select v-model="newSlotForm.hari" :disabled="newSlotForm.apply_to_all_days" class="w-full bg-[#f8fafc] border border-slate-200 rounded-xl px-3 py-2 text-sm text-slate-900 disabled:opacity-50">
                <option v-for="d in ['SENIN', 'SELASA', 'RABU', 'KAMIS', 'JUMAT', 'SABTU']" :key="d" :value="d">{{ d }}</option>
              </select>
            </div>
          </div>

          <label class="flex items-center gap-2 text-xs text-indigo-300 font-semibold cursor-pointer">
            <input type="checkbox" v-model="newSlotForm.apply_to_all_days" class="rounded bg-slate-800 border-slate-200 text-indigo-600" />
            <span>Terapkan ke semua hari (Senin – Sabtu)</span>
          </label>

          <div class="grid grid-cols-2 gap-4">
            <div>
              <label class="block text-[11px] uppercase font-bold text-slate-600 mb-1.5">Tipe Sesi</label>
              <select v-model="newSlotForm.is_kbm" class="w-full bg-[#f8fafc] border border-slate-200 rounded-xl px-3 py-2 text-sm text-slate-900">
                <option :value="true">Jam KBM (Mengajar)</option>
                <option :value="false">Non-KBM (Istirahat/Upacara)</option>
              </select>
            </div>
            <div v-if="newSlotForm.is_kbm">
              <label class="block text-[11px] uppercase font-bold text-slate-600 mb-1.5">Jam Ke-</label>
              <input v-model.number="newSlotForm.jam_ke" type="number" min="1" max="20" required class="w-full bg-[#f8fafc] border border-slate-200 rounded-xl px-3 py-2 text-sm text-slate-900 font-mono" />
            </div>
            <div v-else>
              <label class="block text-[11px] uppercase font-bold text-slate-600 mb-1.5">Keterangan</label>
              <input v-model="newSlotForm.keterangan" type="text" placeholder="Istirahat / Upacara" class="w-full bg-[#f8fafc] border border-slate-200 rounded-xl px-3 py-2 text-sm text-slate-900" />
            </div>
          </div>

          <div class="grid grid-cols-2 gap-4">
            <div>
              <label class="block text-[11px] uppercase font-bold text-slate-600 mb-1.5">Waktu Mulai (HH:MM)</label>
              <input v-model="newSlotForm.waktu_mulai" type="time" required class="w-full bg-[#f8fafc] border border-slate-200 rounded-xl px-3 py-2 text-sm text-slate-900 font-mono" />
            </div>
            <div>
              <label class="block text-[11px] uppercase font-bold text-slate-600 mb-1.5">Waktu Selesai (HH:MM)</label>
              <input v-model="newSlotForm.waktu_selesai" type="time" required class="w-full bg-[#f8fafc] border border-slate-200 rounded-xl px-3 py-2 text-sm text-slate-900 font-mono" />
            </div>
          </div>

          <div class="pt-4 border-t border-slate-200 flex justify-end gap-2">
            <button type="button" @click="showAddModal = false" class="px-4 py-2 bg-slate-100 hover:bg-slate-100 rounded-xl text-xs font-bold text-slate-700">Batal</button>
            <button type="submit" :disabled="newSlotForm.processing" class="px-5 py-2 bg-emerald-600 hover:bg-emerald-500 rounded-xl text-xs font-bold text-white disabled:opacity-50">
              {{ newSlotForm.processing ? 'Menambahkan...' : 'Tambah Slot' }}
            </button>
          </div>
        </form>
      </div>
    </div>
  </AppLayout>
</template>

<script setup>
import { ref, reactive, watch } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';

const props = defineProps({
  schedules: Object,
});

const activeShift = ref('PAGI');
const isSaving = ref(false);
const successMessage = ref('');
const errorMessage = ref('');
const showAddModal = ref(false);

const formData = reactive({});
const dirtyItems = ref(new Set());

const newSlotForm = useForm({
  shift: 'PAGI',
  hari: 'SENIN',
  jam_ke: 1,
  waktu_mulai: '07:00',
  waktu_selesai: '07:45',
  is_kbm: true,
  keterangan: '',
  apply_to_all_days: false,
});

const formatTime = (timeStr) => {
  if (!timeStr) return '';
  return timeStr.substring(0, 5);
};

const syncFormData = (schedulesObj) => {
  Object.keys(formData).forEach((k) => delete formData[k]);
  dirtyItems.value.clear();
  ['PAGI', 'SIANG'].forEach((shift) => {
    if (schedulesObj && schedulesObj[shift]) {
      Object.keys(schedulesObj[shift]).forEach((hari) => {
        schedulesObj[shift][hari].forEach((item) => {
          const start = formatTime(item.waktu_mulai);
          const end = formatTime(item.waktu_selesai);
          formData[item.id] = {
            id: item.id,
            waktu_mulai: start,
            waktu_selesai: end,
            _original_mulai: start,
            _original_selesai: end,
          };
        });
      });
    }
  });
};

syncFormData(props.schedules);
watch(() => props.schedules, (val) => syncFormData(val), { deep: true });

const markDirty = (id) => {
  dirtyItems.value.add(id);
};

const isDirty = (id) => {
  if (!formData[id]) return false;
  return formData[id].waktu_mulai !== formData[id]._original_mulai ||
         formData[id].waktu_selesai !== formData[id]._original_selesai;
};

const saveChanges = () => {
  const itemsToSave = [];
  const timeRegex = /^([0-1]?[0-9]|2[0-3]):[0-5][0-9]$/;
  let hasError = false;

  dirtyItems.value.forEach((id) => {
    if (isDirty(id)) {
      const start = formData[id].waktu_mulai;
      const end = formData[id].waktu_selesai;
      if (!timeRegex.test(start) || !timeRegex.test(end)) {
        hasError = true;
        return;
      }
      itemsToSave.push({
        id: formData[id].id,
        waktu_mulai: start.length === 5 ? `${start}:00` : start,
        waktu_selesai: end.length === 5 ? `${end}:00` : end,
      });
    }
  });

  if (hasError) {
    errorMessage.value = 'Format waktu harus HH:MM (contoh: 13:30).';
    setTimeout(() => (errorMessage.value = ''), 5000);
    return;
  }

  if (itemsToSave.length === 0) {
    successMessage.value = 'Tidak ada perubahan jam yang perlu disimpan.';
    setTimeout(() => (successMessage.value = ''), 3000);
    return;
  }

  isSaving.value = true;
  router.post('/admin/jadwal-jp', { schedules: itemsToSave }, {
    preserveScroll: true,
    onSuccess: (page) => {
      isSaving.value = false;
      successMessage.value = page.props.flash?.success || 'Jadwal JP berhasil diperbarui!';
      dirtyItems.value.clear();
      setTimeout(() => (successMessage.value = ''), 4000);
    },
    onError: () => {
      isSaving.value = false;
      errorMessage.value = 'Gagal menyimpan perubahan waktu.';
      setTimeout(() => (errorMessage.value = ''), 5000);
    },
  });
};

const openAddSlotModal = () => {
  newSlotForm.shift = activeShift.value;
  showAddModal.value = true;
};

const submitNewSlot = () => {
  newSlotForm.post('/admin/jadwal-jp/slot', {
    preserveScroll: true,
    onSuccess: () => { showAddModal.value = false; },
  });
};

const deleteSlot = (item) => {
  if (!confirm(`Hapus slot ${item.is_kbm ? 'Jam ke-' + item.jam_ke : (item.keterangan || 'Istirahat')} (${item.hari})?`)) return;
  router.delete(`/admin/jadwal-jp/slot/${item.id}`, { preserveScroll: true });
};
</script>

<style scoped>
.fade-enter-active,
.fade-leave-active {
  transition: opacity 0.3s ease, transform 0.3s ease;
}
.fade-enter-from,
.fade-leave-to {
  opacity: 0;
  transform: translateY(-10px);
}
</style>

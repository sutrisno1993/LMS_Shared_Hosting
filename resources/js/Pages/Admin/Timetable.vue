<template>
  <Head title="Penyusun Jadwal Pelajaran (Timetable)" />

  <AppLayout
    title="Penyusun Jadwal Pelajaran (Timetable)"
    subtitle="Atur jadwal mingguan per kelas dan guru pengajar secara langsung dan fleksibel"
  >
    <template #topbar-actions>
      <button
        @click="refreshTodayKbm"
        class="px-4 py-2 bg-emerald-600 hover:bg-emerald-500 text-white rounded-xl text-xs font-bold shadow-lg shadow-emerald-500/20 flex items-center gap-1.5"
      >
        <span>🔄</span> Sync Sesi KBM Hari Ini
      </button>
    </template>

    <!-- Selector Bar -->
    <div class="rounded-2xl border border-slate-200 p-5 mb-6 flex flex-wrap items-center justify-between gap-4" style="background: var(--card)">
      <div class="flex flex-wrap items-center gap-4">
        <div>
          <label class="block text-[10px] font-bold text-slate-500 uppercase mb-1">Pilih Kelas</label>
          <select
            v-model="kelasId"
            @change="changeClass"
            class="bg-[#f8fafc] border border-slate-200 rounded-xl px-4 py-2 text-sm font-bold text-slate-900 outline-none focus:border-indigo-500 min-w-[220px]"
          >
            <option v-for="cls in classes" :key="cls.id_kelas" :value="cls.id_kelas">
              {{ cls.nama_kelas }} ({{ cls.shift_operasional }})
            </option>
          </select>
        </div>
        <div v-if="selectedClass" class="text-xs text-slate-600 pt-4">
          Shift: <strong class="text-sky-400">{{ selectedClass.shift_operasional }}</strong> •
          Mapel Teralokasi: <strong class="text-slate-900">{{ classSubjects.length }}</strong> •
          Slot Terisi: <strong class="text-emerald-400">{{ timetables.length }}</strong>
        </div>
      </div>

      <Link
        v-if="kelasId"
        :href="`/admin/kurikulum-kelas?id_kelas=${kelasId}`"
        class="px-3.5 py-2 bg-indigo-500/10 hover:bg-indigo-500/20 text-indigo-300 border border-indigo-500/20 rounded-xl text-xs font-bold"
      >
        🧩 Atur Alokasi Mapel Kelas Ini
      </Link>
    </div>

    <!-- NOTIFIKASI JADWAL BENTROK & SLOT KOSONG PER KELAS -->
    <div v-if="(scheduleConflicts && scheduleConflicts.length > 0) || (emptySlotsSummary && emptySlotsSummary.length > 0)" class="grid grid-cols-1 lg:grid-cols-2 gap-4 mb-6">
      <div
        v-if="scheduleConflicts && scheduleConflicts.length > 0"
        class="rounded-2xl border border-rose-500/40 p-4 space-y-2.5"
        style="background: var(--card)"
      >
        <div class="flex items-center justify-between gap-2">
          <div class="text-xs font-black text-rose-500">🚨 {{ scheduleConflicts.length }} Jadwal Guru Bentrok Terdeteksi</div>
          <span class="px-2 py-0.5 rounded-full bg-rose-600 text-white text-[10px] font-bold">Perlu Diperbaiki</span>
        </div>
        <div class="max-h-36 overflow-y-auto space-y-1.5 pr-1">
          <div
            v-for="(c, idx) in scheduleConflicts"
            :key="idx"
            class="p-2.5 rounded-xl border border-rose-500/25 bg-slate-100 text-xs flex flex-wrap items-center justify-between gap-2"
          >
            <div>
              <strong class="text-slate-900">{{ c.nama_guru }}</strong>
              <span class="text-slate-600"> • {{ c.hari }} Jam ke-{{ c.jam_ke }}</span>
            </div>
            <div class="text-[11px] font-bold text-rose-500">
              Bentrok di: {{ c.kelas_list.join(' & ') }}
            </div>
          </div>
        </div>
      </div>

      <div
        v-if="emptySlotsSummary && emptySlotsSummary.length > 0"
        class="rounded-2xl border border-amber-500/40 p-4 space-y-2.5"
        style="background: var(--card)"
      >
        <div class="flex items-center justify-between gap-2">
          <div class="text-xs font-black text-amber-500">🕳️ {{ emptySlotsSummary.length }} Kelas Masih Memiliki Slot Kosong</div>
          <span class="text-[11px] text-slate-600">Klik kelas untuk langsung mengisi</span>
        </div>
        <div class="max-h-36 overflow-y-auto space-y-1.5 pr-1">
          <div
            v-for="es in emptySlotsSummary"
            :key="es.id_kelas"
            @click="jumpToClass(es.id_kelas)"
            class="p-2.5 rounded-xl border border-amber-500/25 bg-slate-100 hover:bg-slate-200 cursor-pointer text-xs space-y-1"
          >
            <div class="flex items-center justify-between">
              <strong class="text-slate-900">{{ es.nama_kelas }} ({{ es.shift }})</strong>
              <span class="px-2 py-0.5 rounded-md bg-amber-500 text-white text-[10px] font-bold">
                {{ es.empty_count }} slot kosong
              </span>
            </div>
            <div class="text-[11px] text-slate-600 truncate">
              {{ es.empty_slots.slice(0, 6).map(s => `${s.hari} J${s.jam_ke}`).join(', ') }}<span v-if="es.empty_slots.length > 6">...</span>
            </div>
          </div>
        </div>
      </div>
    </div>

    <div v-if="classSubjects.length === 0" class="mb-6 p-4 rounded-xl border border-amber-500/30 bg-amber-500/10 text-amber-300 text-xs flex items-center justify-between gap-4">
      <span>⚠️ Kelas ini belum memiliki alokasi mata pelajaran. Tambahkan mapel terlebih dahulu di menu <strong>Alokasi Mapel Kelas</strong> agar bisa dijadwalkan di grid bawah.</span>
      <Link :href="`/admin/kurikulum-kelas?id_kelas=${kelasId}`" class="px-3 py-1.5 bg-amber-500 text-black font-bold rounded-lg whitespace-nowrap">
        Atur Mapel
      </Link>
    </div>

    <!-- Weekly Timetable Grid -->
    <div class="rounded-2xl border border-slate-200 overflow-hidden" style="background: var(--card)">
      <div class="overflow-x-auto">
        <table class="w-full text-left border-collapse min-w-[900px]">
          <thead>
            <tr class="border-b border-slate-200 bg-black/30">
              <th class="px-4 py-3.5 text-[10px] font-bold text-slate-600 uppercase tracking-wider w-24">Jam Ke-</th>
              <th v-for="day in days" :key="day" class="px-3 py-3.5 text-[11px] font-bold text-slate-700 uppercase tracking-wider text-center border-l border-slate-200">
                {{ day }}
              </th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="jam in jamList" :key="jam" class="border-b border-slate-200 hover:bg-white/[0.02]">
              <td class="px-4 py-3 align-top">
                <div class="font-black text-sm text-indigo-400">Jam {{ jam }}</div>
                <div class="text-[10px] text-slate-500 font-mono">{{ getJamTimeHint(jam) }}</div>
              </td>
              <td
                v-for="day in days"
                :key="day + '-' + jam"
                class="p-2 border-l border-slate-200 align-top min-w-[140px]"
              >
                <div
                  v-if="getSlot(day, jam)"
                  @click="openSlotModal(day, jam, getSlot(day, jam))"
                  class="p-2.5 rounded-xl border cursor-pointer transition-all group bg-indigo-600/15 border-indigo-500/30 hover:border-indigo-400"
                >
                  <div class="flex items-start justify-between gap-1">
                    <div class="text-xs font-bold text-slate-900 leading-snug">
                      {{ getSlot(day, jam).class_subject?.subject?.nama_mapel || '-' }}
                    </div>
                    <button
                      @click.stop="removeSlot(getSlot(day, jam))"
                      class="opacity-0 group-hover:opacity-100 text-rose-400 hover:text-rose-300 text-xs font-bold px-1"
                      title="Kosongkan slot"
                    >
                      ✕
                    </button>
                  </div>
                  <div class="text-[11px] text-slate-700 mt-1 truncate">
                    👨‍🏫 {{ getSlot(day, jam).teacher?.nama_guru || 'Belum ada guru' }}
                  </div>
                  <div v-if="getSlot(day, jam).is_fallback" class="mt-1 flex items-center justify-end text-[9px]">
                    <span class="px-1 rounded bg-orange-500/20 text-orange-300 font-bold">Pengganti</span>
                  </div>
                </div>

                <div
                  v-else-if="getNonKbmSlot(day, jam)"
                  class="w-full h-16 rounded-xl border border-amber-500/30 bg-amber-500/10 text-amber-500 text-xs font-bold flex flex-col items-center justify-center px-2 text-center select-none"
                >
                  <span>🚩 {{ getNonKbmSlot(day, jam).keterangan || 'Non-KBM' }}</span>
                  <span class="text-[9px] font-normal text-slate-500">Bukan Jam Pelajaran</span>
                </div>

                <button
                  v-else
                  @click="openSlotModal(day, jam, null)"
                  :disabled="classSubjects.length === 0"
                  class="w-full h-16 rounded-xl border border-dashed border-slate-200 hover:border-indigo-500/50 hover:bg-indigo-500/5 text-slate-600 hover:text-indigo-300 text-xs font-semibold transition-all flex items-center justify-center disabled:opacity-30 disabled:cursor-not-allowed"
                >
                  + Isi Jadwal
                </button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    <!-- MODAL ASSIGN SLOT TIMETABLE -->
    <div v-if="showModal" class="fixed inset-0 z-[100] bg-black/70 backdrop-blur-sm flex items-center justify-center p-4">
      <div class="bg-[#f1f5f9] border border-slate-200 rounded-2xl w-full max-w-md overflow-hidden shadow-2xl">
        <div class="px-6 py-4 border-b border-slate-200 bg-indigo-600/20 flex items-center justify-between">
          <h3 class="font-black text-base text-slate-900">
            🗓️ {{ modalTitle }}
          </h3>
          <button @click="showModal = false" class="text-slate-600 hover:text-slate-900 text-xl font-bold">×</button>
        </div>

        <form @submit.prevent="submitSlot" class="p-6 space-y-4">
          <div>
            <label class="block text-[11px] uppercase font-bold text-slate-600 mb-1.5">Mata Pelajaran (dari Alokasi Kelas) *</label>
            <select
              v-model="slotForm.id_class_subject"
              @change="onClassSubjectChange"
              required
              class="w-full bg-[#f8fafc] border border-slate-200 rounded-xl px-3.5 py-2.5 text-sm text-slate-900 outline-none focus:border-indigo-500"
            >
              <option value="" disabled>-- Pilih Mata Pelajaran --</option>
              <option v-for="cs in classSubjects" :key="cs.id_class_subject" :value="cs.id_class_subject">
                {{ cs.subject?.nama_mapel }} ({{ cs.durasi_jp }} JP)
              </option>
            </select>
          </div>

          <div>
            <label class="block text-[11px] uppercase font-bold text-slate-600 mb-1.5">Guru Pengajar *</label>
            <select
              v-model="slotForm.id_guru"
              class="w-full bg-[#f8fafc] border border-slate-200 rounded-xl px-3.5 py-2.5 text-sm text-slate-900 outline-none focus:border-indigo-500"
            >
              <option :value="null">-- Kosong / Belum Ditentukan --</option>
              <optgroup v-if="recommendedTeachers.length > 0" label="Guru Pengampu Mapel Ini (Many-to-Many)">
                <option v-for="t in recommendedTeachers" :key="'rec-'+t.id_guru" :value="t.id_guru">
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

          <label class="flex items-center gap-2 text-xs text-slate-700 cursor-pointer">
            <input type="checkbox" v-model="slotForm.is_fallback" class="rounded bg-slate-800 border-slate-200 text-indigo-600" />
            <span>Tandai sebagai Guru Pengganti / Fallback</span>
          </label>

          <div class="pt-4 border-t border-slate-200 flex justify-end gap-2">
            <button type="button" @click="showModal = false" class="px-4 py-2 bg-slate-100 hover:bg-slate-100 rounded-xl text-xs font-bold text-slate-700">
              Batal
            </button>
            <button type="submit" :disabled="slotForm.processing" class="px-5 py-2 bg-indigo-600 hover:bg-indigo-500 rounded-xl text-xs font-bold text-white disabled:opacity-50">
              {{ slotForm.processing ? 'Menyimpan...' : 'Simpan Slot Jadwal' }}
            </button>
          </div>
        </form>
      </div>
    </div>
  </AppLayout>
</template>

<script setup>
import { ref, computed } from 'vue';
import { Head, Link, useForm, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';

const props = defineProps({
  classes: Array,
  selectedKelasId: Number,
  selectedClass: Object,
  classSubjects: Array,
  timetables: Array,
  jpSlots: Array,
  nonKbmSlots: { type: Array, default: () => [] },
  maxJam: Number,
  teachers: Array,
  days: Array,
  scheduleConflicts: { type: Array, default: () => [] },
  emptySlotsSummary: { type: Array, default: () => [] },
});

const kelasId = ref(props.selectedKelasId || (props.classes?.[0]?.id_kelas ?? null));
const showModal = ref(false);

const slotForm = useForm({
  id_class_subject: '',
  hari: 'SENIN',
  jam_ke: 1,
  id_guru: null,
  is_fallback: false,
});

const jamList = computed(() => {
  const arr = [];
  for (let i = 1; i <= (props.maxJam || 10); i++) {
    arr.push(i);
  }
  return arr;
});

const modalTitle = computed(() => {
  return `${props.selectedClass?.nama_kelas || ''} • ${slotForm.hari} Jam ke-${slotForm.jam_ke}`;
});

const recommendedTeachers = computed(() => {
  if (!slotForm.id_class_subject) return [];
  const cs = (props.classSubjects || []).find((c) => c.id_class_subject === Number(slotForm.id_class_subject));
  if (!cs) return [];
  return (props.teachers || []).filter((t) =>
    (t.subjects || []).some((s) => s.id_mapel === cs.id_mapel)
  );
});

const getSlot = (hari, jamKe) => {
  return (props.timetables || []).find(
    (t) => t.hari?.toUpperCase() === hari && Number(t.jam_ke) === Number(jamKe)
  );
};

const getNonKbmSlot = (hari, jamKe) => {
  return (props.nonKbmSlots || []).find(
    (s) => s.hari?.toUpperCase() === hari && Number(s.jam_ke) === Number(jamKe)
  );
};

const getJamTimeHint = (jamKe) => {
  const slot = (props.jpSlots || []).find((j) => Number(j.jam_ke) === Number(jamKe));
  if (!slot) return '';
  return `${slot.waktu_mulai?.substring(0, 5)}-${slot.waktu_selesai?.substring(0, 5)}`;
};

const changeClass = () => {
  router.get('/admin/timetable', { id_kelas: kelasId.value }, { preserveState: false });
};

const jumpToClass = (id) => {
  kelasId.value = id;
  changeClass();
};

const openSlotModal = (hari, jamKe, existing) => {
  slotForm.hari = hari;
  slotForm.jam_ke = jamKe;
  if (existing) {
    slotForm.id_class_subject = existing.id_class_subject;
    slotForm.id_guru = existing.id_guru;
    slotForm.is_fallback = !!existing.is_fallback;
  } else {
    slotForm.id_class_subject = '';
    slotForm.id_guru = null;
    slotForm.is_fallback = false;
  }
  showModal.value = true;
};

const onClassSubjectChange = () => {
  const cs = (props.classSubjects || []).find((c) => c.id_class_subject === Number(slotForm.id_class_subject));
  if (cs && cs.id_guru_mutlak && !slotForm.id_guru) {
    slotForm.id_guru = cs.id_guru_mutlak;
  }
};

const submitSlot = () => {
  slotForm.post('/admin/timetable', {
    preserveScroll: true,
    onSuccess: () => { showModal.value = false; },
  });
};

const removeSlot = (slot) => {
  if (!confirm(`Kosongkan jadwal ${slot.hari} Jam ke-${slot.jam_ke}?`)) return;
  router.delete(`/admin/timetable/${slot.id_timetable}`, { preserveScroll: true });
};

const refreshTodayKbm = () => {
  router.post('/admin/timetable/refresh-kbm', {}, { preserveScroll: true });
};
</script>

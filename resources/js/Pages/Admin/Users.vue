<template>
  <Head title="Manajemen User & Hak Akses" />

  <AppLayout
    title="Manajemen User & Hak Akses"
    subtitle="Buat akun staf/admin dan atur hak akses Read-Only atau Read & Write per bidang"
  >
    <template #topbar-actions>
      <button
        v-if="canWrite"
        type="button"
        @click="openCreate"
        class="px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white text-xs font-bold shadow"
      >
        + Tambah User
      </button>
    </template>

    <div class="rounded-2xl border border-slate-200 overflow-hidden" style="background: var(--card)">
      <div class="overflow-x-auto">
        <table class="w-full text-left">
          <thead>
            <tr class="border-b border-slate-200 bg-slate-100 text-[10px] font-bold uppercase text-slate-600">
              <th class="px-4 py-3">Nama &amp; Email</th>
              <th class="px-4 py-3">Hak Akses Per Bidang</th>
              <th class="px-4 py-3 text-right">Aksi</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="u in users" :key="u.id" class="border-b border-slate-200 text-xs">
              <td class="px-4 py-3.5 align-top">
                <div class="font-bold text-slate-900">{{ u.name }}</div>
                <div class="text-[11px] text-slate-500 font-mono">{{ u.email }}</div>
              </td>
              <td class="px-4 py-3.5">
                <div v-if="u.permissions === null" class="inline-flex px-2.5 py-1 rounded-full bg-emerald-600 text-white text-[10px] font-bold">
                  🔓 Full Access (Super Admin)
                </div>
                <div v-else class="flex flex-wrap gap-1.5">
                  <span
                    v-for="(meta, key) in modules"
                    :key="key"
                    class="px-2 py-0.5 rounded-md text-[10px] font-bold border"
                    :class="badgeClass(u.permissions?.[key] || 'none')"
                  >
                    {{ meta.label }}: {{ labelAccess(u.permissions?.[key] || 'none') }}
                  </span>
                </div>
              </td>
              <td class="px-4 py-3.5 text-right whitespace-nowrap align-top">
                <div v-if="canWrite" class="inline-flex gap-1.5">
                  <button
                    type="button"
                    @click="openEdit(u)"
                    class="px-3 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 border border-slate-200 text-xs font-bold text-slate-800"
                  >
                    ✏️ Edit
                  </button>
                  <button
                    type="button"
                    @click="removeUser(u)"
                    class="px-3 py-1.5 rounded-lg bg-rose-600 hover:bg-rose-500 text-white text-xs font-bold"
                  >
                    🗑️
                  </button>
                </div>
                <span v-else class="text-[11px] text-slate-500">Read-Only</span>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    <!-- Modal Tambah / Edit User -->
    <div v-if="showModal" class="fixed inset-0 z-50 bg-black/75 backdrop-blur-sm flex items-center justify-center p-4">
      <form @submit.prevent="submit" class="w-full max-w-2xl rounded-2xl border border-slate-200 overflow-hidden shadow-2xl flex flex-col max-h-[90vh]" style="background: var(--card)">
        <div class="px-6 py-4 border-b border-slate-200 bg-slate-100 flex items-center justify-between">
          <h3 class="font-black text-sm text-slate-900">{{ editingId ? 'Edit User & Hak Akses' : 'Tambah User Baru' }}</h3>
          <button type="button" @click="showModal = false" class="text-slate-600 hover:text-slate-900 font-bold text-lg">✕</button>
        </div>

        <div class="p-6 overflow-y-auto space-y-4">
          <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
              <label class="block text-[11px] font-bold uppercase text-slate-600 mb-1">Nama Lengkap *</label>
              <input v-model="form.name" type="text" required class="w-full rounded-xl border border-slate-200 bg-[#f8fafc] px-3.5 py-2 text-xs text-slate-900" />
            </div>
            <div>
              <label class="block text-[11px] font-bold uppercase text-slate-600 mb-1">Email Login *</label>
              <input v-model="form.email" type="email" required class="w-full rounded-xl border border-slate-200 bg-[#f8fafc] px-3.5 py-2 text-xs text-slate-900" />
            </div>
          </div>

          <div>
            <label class="block text-[11px] font-bold uppercase text-slate-600 mb-1">
              Password {{ editingId ? '(Kosongkan jika tidak diubah)' : '*' }}
            </label>
            <input v-model="form.password" type="password" :required="!editingId" class="w-full rounded-xl border border-slate-200 bg-[#f8fafc] px-3.5 py-2 text-xs text-slate-900" />
          </div>

          <div class="pt-2 border-t border-slate-200 space-y-3">
            <div class="flex items-center justify-between">
              <div class="text-xs font-black text-slate-900">Matriks Hak Akses Per Bidang</div>
              <label class="inline-flex items-center gap-2 cursor-pointer">
                <input type="checkbox" v-model="isFullAccess" class="accent-emerald-600" />
                <span class="text-xs font-bold text-emerald-500">Full Access (Super Admin)</span>
              </label>
            </div>

            <div v-if="!isFullAccess" class="space-y-2">
              <div
                v-for="(meta, key) in modules"
                :key="key"
                class="p-3 rounded-xl border border-slate-200 bg-slate-100 flex flex-col sm:flex-row sm:items-center justify-between gap-2"
              >
                <div>
                  <div class="text-xs font-bold text-slate-900">{{ meta.label }}</div>
                  <div class="text-[11px] text-slate-600">{{ meta.desc }}</div>
                </div>
                <select
                  v-model="form.permissions[key]"
                  class="rounded-lg border border-slate-200 bg-[#f8fafc] px-3 py-1.5 text-xs font-bold text-slate-900 shrink-0"
                >
                  <option value="none">🚫 Tidak Ada</option>
                  <option value="read">👁️ Read-Only</option>
                  <option value="write">✏️ Read &amp; Write</option>
                </select>
              </div>
            </div>
          </div>
        </div>

        <div class="px-6 py-4 border-t border-slate-200 bg-slate-100 flex justify-end gap-2">
          <button type="button" @click="showModal = false" class="px-4 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 border border-slate-200 text-xs font-bold text-slate-700">Batal</button>
          <button type="submit" :disabled="form.processing" class="px-5 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white text-xs font-black disabled:opacity-40">
            {{ form.processing ? 'Menyimpan...' : '💾 Simpan User' }}
          </button>
        </div>
      </form>
    </div>
  </AppLayout>
</template>

<script setup>
import { ref } from 'vue';
import { Head, useForm, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';

const props = defineProps({
  users: Array,
  modules: Object,
  canWrite: Boolean,
});

const showModal = ref(false);
const editingId = ref(null);
const isFullAccess = ref(false);

const defaultPerms = () => {
  const obj = {};
  Object.keys(props.modules || {}).forEach((k) => { obj[k] = 'read'; });
  return obj;
};

const form = useForm({
  name: '',
  email: '',
  password: '',
  permissions: defaultPerms(),
});

const openCreate = () => {
  editingId.value = null;
  isFullAccess.value = false;
  form.name = '';
  form.email = '';
  form.password = '';
  form.permissions = defaultPerms();
  showModal.value = true;
};

const openEdit = (u) => {
  editingId.value = u.id;
  isFullAccess.value = u.permissions === null;
  form.name = u.name;
  form.email = u.email;
  form.password = '';
  form.permissions = u.permissions ? { ...defaultPerms(), ...u.permissions } : defaultPerms();
  showModal.value = true;
};

const submit = () => {
  const payload = {
    name: form.name,
    email: form.email,
    password: form.password || undefined,
    permissions: isFullAccess.value ? null : form.permissions,
  };
  if (editingId.value) {
    router.put(`/admin/users/${editingId.value}`, payload, {
      preserveScroll: true,
      onSuccess: () => { showModal.value = false; },
    });
  } else {
    router.post('/admin/users', payload, {
      preserveScroll: true,
      onSuccess: () => { showModal.value = false; },
    });
  }
};

const removeUser = (u) => {
  if (!confirm(`Hapus user "${u.name}"?`)) return;
  router.delete(`/admin/users/${u.id}`, { preserveScroll: true });
};

const labelAccess = (v) => ({ none: 'Tidak Ada', read: 'Read-Only', write: 'Read & Write' }[v] || v);
const badgeClass = (v) => ({
  none: 'bg-slate-100 border-slate-200 text-slate-500',
  read: 'bg-sky-500/15 border-sky-500/30 text-sky-600',
  write: 'bg-emerald-500/15 border-emerald-500/30 text-emerald-600',
}[v] || 'bg-slate-100 border-slate-200 text-slate-500');
</script>

<template>
  <Head :title="`Login ${intent === 'walikelas' ? 'Wali Kelas' : 'Guru'} - ${$page.props.app.branch.name}`" />

  <div class="min-h-screen flex items-center justify-center relative overflow-hidden transition-all duration-500"
       :style="isBekasi ? 'background: linear-gradient(135deg, #ecfdf5 0%, #d1fae5 50%, #f0fdf4 100%)' : 'background: linear-gradient(135deg, #eef2ff 0%, #e0e7ff 50%, #f5f3ff 100%)'">

    <!-- Animated background orbs -->
    <div class="absolute w-96 h-96 rounded-full opacity-30 blur-3xl animate-pulse transition-all duration-500"
         :style="isBekasi ? 'background:#10B981; top:-100px; left:-100px;' : 'background:#4F46E5; top:-100px; left:-100px;'"></div>
    <div class="absolute w-72 h-72 rounded-full opacity-30 blur-3xl transition-all duration-500"
         :style="isBekasi ? 'background:#0D9488; bottom:-80px; right:-80px; animation: pulse 4s ease-in-out infinite alternate;' : 'background:#7C3AED; bottom:-80px; right:-80px; animation: pulse 4s ease-in-out infinite alternate;'"></div>
    <div class="absolute w-52 h-52 rounded-full opacity-20 blur-3xl animate-bounce transition-all duration-500"
         :style="isBekasi ? 'background:#84CC16; bottom:100px; left:200px; animation-duration: 6s;' : 'background:#2563EB; bottom:100px; left:200px; animation-duration: 6s;'"></div>

    <div class="absolute inset-0 opacity-5"
         style="background-image: linear-gradient(rgba(255,255,255,0.5) 1px, transparent 1px), linear-gradient(90deg, rgba(255,255,255,0.5) 1px, transparent 1px); background-size: 50px 50px;"></div>

    <div class="relative z-10 w-full max-w-md px-4">
      <!-- Back Button -->
      <Link href="/login" class="inline-flex items-center gap-2 text-sm text-slate-600 hover:text-slate-900 mb-6 transition-colors">
        <span>←</span> Kembali ke Portal
      </Link>

      <div class="glass-card p-10 shadow-2xl shadow-black/50 rounded-3xl" style="background: rgba(255,255,255,0.9); backdrop-filter: blur(20px); border: 1px solid rgba(255,255,255,0.05);">

        <div class="text-center mb-9">
          <div class="w-16 h-16 mx-auto mb-4 rounded-2xl flex items-center justify-center text-3xl shadow-xl transition-all duration-500"
               :class="isBekasi ? 'bg-gradient-to-br from-emerald-500 to-teal-600 shadow-emerald-500/40' : 'bg-gradient-to-br from-indigo-500 to-violet-600 shadow-indigo-500/40'">
            {{ intent === 'walikelas' ? '🏠' : '📚' }}
          </div>
          <h1 class="text-xl font-bold text-slate-900">Login {{ intent === 'walikelas' ? 'Wali Kelas' : 'Guru' }}</h1>
          <p class="text-xs text-slate-700 mt-1">Gunakan No. WhatsApp Anda ({{ $page.props.app.branch.name }})</p>
        </div>

        <form @submit.prevent="submit" class="space-y-4">
          <div>
            <label class="block text-[11px] font-semibold text-slate-500 uppercase tracking-wider mb-2">No WhatsApp</label>
            <div class="relative">
              <span class="absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-500">📱</span>
              <input
                v-model="form.no_wa"
                type="text"
                required
                placeholder="0812xxxxxx"
                :class="[
                  'w-full bg-slate-100 border border-slate-200 rounded-xl py-3.5 pl-10 pr-4 text-sm text-white placeholder-slate-600 outline-none transition-all duration-300',
                  isBekasi ? 'focus:border-emerald-500 focus:bg-emerald-500/10 focus:ring-2 focus:ring-emerald-500/20' : 'focus:border-indigo-500 focus:bg-indigo-500/10 focus:ring-2 focus:ring-indigo-500/20'
                ]"
              />
            </div>
            <p v-if="form.errors.no_wa" class="text-red-400 text-xs mt-1">{{ form.errors.no_wa }}</p>
          </div>

          <div>
            <label class="block text-[11px] font-semibold text-slate-500 uppercase tracking-wider mb-2">Password / PIN</label>
            <div class="relative">
              <span class="absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-500">🔒</span>
              <input
                v-model="form.password"
                :type="showPass ? 'text' : 'password'"
                required
                placeholder="••••••••"
                :class="[
                  'w-full bg-slate-100 border border-slate-200 rounded-xl py-3.5 pl-10 pr-10 text-sm text-white placeholder-slate-600 outline-none transition-all duration-300',
                  isBekasi ? 'focus:border-emerald-500 focus:bg-emerald-500/10 focus:ring-2 focus:ring-emerald-500/20' : 'focus:border-indigo-500 focus:bg-indigo-500/10 focus:ring-2 focus:ring-indigo-500/20'
                ]"
              />
              <button type="button" @click="showPass = !showPass"
                class="absolute right-3.5 top-1/2 -translate-y-1/2 text-slate-600 hover:text-slate-600 transition-colors text-sm">
                {{ showPass ? '🙈' : '👁️' }}
              </button>
            </div>
            <p v-if="form.errors.password" class="text-red-400 text-xs mt-1">{{ form.errors.password }}</p>
          </div>

          <button
            type="submit"
            :disabled="form.processing"
            class="w-full relative overflow-hidden py-4 rounded-xl text-sm font-semibold text-slate-900 transition-all duration-300 hover:-translate-y-0.5 disabled:opacity-60 disabled:cursor-not-allowed mt-2"
            :style="isBekasi 
              ? 'background: linear-gradient(135deg, #10B981, #059669); box-shadow: 0 8px 20px rgba(16,185,129,0.4);' 
              : 'background: linear-gradient(135deg, #4F46E5, #7C3AED); box-shadow: 0 8px 20px rgba(79,70,229,0.4);'"
          >
            <span v-if="!form.processing">Masuk ke Dashboard →</span>
            <span v-else>Memverifikasi...</span>
          </button>
        </form>
      </div>
    </div>
  </div>
</template>

<script setup>
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { ref, computed } from 'vue';

const props = defineProps({
  intent: String
});

const page = usePage();
const isBekasi = computed(() => page.props.app.branch.code === 'BKS');

const showPass = ref(false);

const form = useForm({
  no_wa: '',
  password: '',
  intent: props.intent,
});

const submit = () => {
  form.post('/login/guru', {
    onFinish: () => form.reset('password'),
  });
};
</script>

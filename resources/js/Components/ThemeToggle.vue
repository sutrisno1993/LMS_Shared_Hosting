<script setup>
import { ref, onMounted, onUnmounted } from 'vue';
defineProps({ inline: { type: Boolean, default: false } });
const mode = ref(document.documentElement.dataset.theme === 'dark' ? 'dark' : 'light');
function sync() { mode.value = document.documentElement.dataset.theme === 'dark' ? 'dark' : 'light'; }
function setMode(value) {
  mode.value = value;
  document.documentElement.dataset.theme = value;
  try { localStorage.setItem('lms-theme', value); } catch {}
  window.dispatchEvent(new Event('lms-theme-change'));
}
function storageChanged(event) {
  if (event.key === 'lms-theme') {
    document.documentElement.dataset.theme = event.newValue === 'dark' ? 'dark' : 'light';
    sync();
  }
}
onMounted(() => {
  window.addEventListener('storage', storageChanged);
  window.addEventListener('lms-theme-change', sync);
});
onUnmounted(() => {
  window.removeEventListener('storage', storageChanged);
  window.removeEventListener('lms-theme-change', sync);
});
</script>

<template>
  <div class="theme-switch" :class="{ 'theme-switch-inline': inline }" role="group" aria-label="Pengaturan mode tampilan">
    <button type="button" :aria-pressed="mode === 'light'" @click="setMode('light')" title="Gunakan mode terang">☀️ Terang</button>
    <button type="button" :aria-pressed="mode === 'dark'" @click="setMode('dark')" title="Gunakan mode gelap">🌙 Gelap</button>
  </div>
</template>

<style scoped>
.theme-switch { position: fixed; bottom: 1rem; right: 1rem; z-index: 1000; display: flex; gap: .25rem; padding: .3rem; background: var(--card); border: 1px solid var(--border); border-radius: .85rem; box-shadow: 0 4px 20px #0002; }
.theme-switch.theme-switch-inline { position: static; z-index: auto; width: fit-content; box-shadow: none; }
button { padding: .5rem .7rem; border-radius: .6rem; font-size: .75rem; font-weight: 600; color: var(--text); cursor: pointer; }
button[aria-pressed="true"] { background: #4f46e5; color: white; }
button:focus-visible { outline: 2px solid #818cf8; outline-offset: 2px; }
</style>

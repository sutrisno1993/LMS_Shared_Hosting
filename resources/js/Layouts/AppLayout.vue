<template>
  <!-- Mobile Sidebar Backdrop Overlay -->
  <div 
    v-if="mobileSidebarOpen" 
    @click="mobileSidebarOpen = false" 
    class="fixed inset-0 bg-black/60 backdrop-blur-sm z-40 md:hidden"
  ></div>

  <!-- Sidebar -->
  <aside 
    :class="[
      'fixed top-0 left-0 bottom-0 bg-[#ffffff] border-r border-slate-200 flex flex-col z-50 transition-all duration-300',
      isMinimized ? 'md:w-20' : 'md:w-64',
      mobileSidebarOpen ? 'translate-x-0 w-64' : '-translate-x-full md:translate-x-0'
    ]"
  >
    <!-- Logo & Minimize Toggle -->
    <div v-if="showDetails" class="flex items-center justify-between px-5 py-6 border-b border-slate-200">
      <div class="flex items-center gap-3">
        <img
          src="/images/logo-smk11maret.png"
          alt="Logo SMK 11 Maret"
          class="w-10 h-10 object-contain flex-shrink-0"
        />
        <div>
          <div class="text-sm font-bold text-slate-900">{{ $page.props.app.branch.name || 'LMS 11 Maret' }}</div>
          <div class="text-xs text-slate-500">{{ roleLabel }}</div>
        </div>
      </div>
      <button @click="toggleSidebar" class="hidden md:flex w-9 h-9 rounded-xl border border-slate-200 bg-slate-100 hover:bg-slate-200/70 text-slate-600 hover:text-slate-900 items-center justify-center transition-colors cursor-pointer" title="Kecilkan Sidebar" aria-label="Kecilkan Sidebar">
        <NavIcon name="chevron-left" :size="18" />
      </button>
    </div>
    <div v-else class="flex flex-col items-center gap-3 py-6 border-b border-slate-200">
      <img
        src="/images/logo-smk11maret.png"
        alt="Logo SMK 11 Maret"
        class="w-10 h-10 object-contain flex-shrink-0"
      />
      <button @click="toggleSidebar" class="hidden md:flex w-9 h-9 rounded-xl border border-slate-200 bg-slate-100 hover:bg-slate-200/70 text-slate-600 hover:text-slate-900 items-center justify-center transition-colors cursor-pointer" title="Perbesar Sidebar" aria-label="Perbesar Sidebar">
        <NavIcon name="chevron-right" :size="18" />
      </button>
    </div>

    <!-- Navigation -->
    <nav class="flex-1 overflow-y-auto px-3 py-4 space-y-0.5">
      <!-- Mobile-only status widgets -->
      <div class="flex flex-col gap-2.5 px-2 pb-4 mb-4 border-b border-slate-200 md:hidden">
        <!-- Mode Badge hanya untuk Admin -->
        <template v-if="$page.props.auth?.user?.role === 'ADMIN'">
          <div v-if="isSimpleMode" class="flex flex-col gap-1 bg-emerald-500/10 border border-emerald-500/20 px-3 py-2.5 rounded-xl text-emerald-700">
            <div class="flex items-center gap-2">
              <span class="text-amber-500 inline-flex items-center"><NavIcon name="bolt" :size="15" /></span>
              <span class="text-xs font-bold leading-none tracking-tight">Mode Sederhana</span>
            </div>
            <span class="text-[11px] text-slate-600 leading-snug">Tampilan ringkas untuk guru (tanpa jadwal jam tetap; berbeda dengan Mode Pro).</span>
          </div>
          <div v-else class="flex flex-col gap-1 bg-emerald-500/10 border border-emerald-500/20 px-3 py-2.5 rounded-xl text-emerald-700">
            <div class="flex items-center gap-2">
              <span class="text-emerald-500 inline-flex items-center"><NavIcon name="calendar" :size="15" /></span>
              <span class="text-xs font-bold leading-none tracking-tight">Mode Pro • {{ currentJpText }}</span>
            </div>
            <span class="text-[11px] text-slate-600 leading-snug">Menggunakan jadwal jam pelajaran tetap &amp; check-in (lawannya Mode Sederhana).</span>
          </div>
        </template>
        <div v-else-if="!isSimpleMode" class="flex items-center gap-2 bg-emerald-500/10 border border-emerald-500/20 px-3 py-2 rounded-xl text-emerald-700">
          <span class="text-emerald-500 inline-flex items-center"><NavIcon name="calendar" :size="15" /></span>
          <span class="text-xs font-bold leading-none tracking-tight">{{ currentJpText }}</span>
        </div>

        <!-- Jam Server Widget (Clickable if in local environment to override time) -->
        <button
          v-if="$page.props.app?.is_local_env"
          @click="openDevTimeModal"
          :class="[
            'flex items-center gap-2.5 px-3 py-2 rounded-xl border transition-all text-left w-full cursor-pointer',
            $page.props.app?.is_mock_time 
              ? 'bg-amber-500/10 border-amber-500/40 hover:bg-amber-500/20 text-amber-400 font-bold' 
              : 'bg-[#f1f5f9]/80 border-slate-200 hover:bg-slate-100 text-white'
          ]"
          title="Klik untuk memanipulasi waktu (Dev Mode)"
        >
          <span class="text-indigo-500 inline-flex items-center"><NavIcon name="clock" :size="15" /></span>
          <div class="flex flex-col justify-center">
            <span class="text-[9px] font-bold uppercase tracking-widest leading-none mb-0.5" :class="$page.props.app?.is_mock_time ? 'text-amber-500' : 'text-slate-500'">
              {{ $page.props.app?.is_mock_time ? 'Simulasi Jam' : 'Jam Server' }}
            </span>
            <span class="text-sm font-mono font-bold leading-none tracking-tight">{{ serverTimeString }}</span>
          </div>
        </button>
        <div
          v-else
          class="flex items-center gap-2.5 bg-[#f1f5f9]/80 border border-slate-200 px-3 py-2 rounded-xl"
        >
          <span class="text-indigo-500 inline-flex items-center"><NavIcon name="clock" :size="15" /></span>
          <div class="flex flex-col justify-center">
            <span class="text-[9px] font-bold text-slate-500 uppercase tracking-widest leading-none mb-0.5">Jam Server</span>
            <span class="text-sm font-mono font-bold text-slate-900 leading-none tracking-tight">{{ serverTimeString }}</span>
          </div>
        </div>
      </div>

      <!-- Banner Penguncian Navigasi Samping Saat Sesi KBM Sedang Berjalan -->
      <div
        v-if="lockSidebar && showDetails"
        class="mx-2 mb-3 p-3 rounded-xl bg-amber-500/10 border border-amber-500/30 text-amber-500 space-y-1"
      >
        <div class="text-[11px] font-extrabold flex items-center gap-1.5">
          <NavIcon name="lock" :size="13" /> Sesi KBM Dikunci
        </div>
        <div class="text-[10px] leading-relaxed text-slate-600">
          Navigasi samping dikunci selama KBM aktif agar sesi tidak tertutup tanpa sengaja. Tekan <strong>Akhiri Sesi KBM</strong> jika kelas selesai.
        </div>
      </div>

      <template v-for="section in resolvedNavigation" :key="section.label">
        <button
          v-if="showDetails"
          type="button"
          @click="toggleSection(section.label)"
          :aria-expanded="!collapsedSections[section.label]"
          title="Klik untuk buka atau tutup daftar menu"
          class="w-full min-h-[38px] mt-2 px-2.5 py-1.5 rounded-xl flex items-center justify-between text-xs font-bold text-slate-600 hover:text-slate-900 hover:bg-slate-100 uppercase tracking-wider transition-colors cursor-pointer"
        >
          <span>{{ section.label }}</span>
          <span class="w-6 h-6 rounded-lg bg-slate-100 border border-slate-200 flex items-center justify-center text-slate-600 shrink-0">
            <NavIcon
              name="chevron-right"
              :size="15"
              class="transition-transform duration-150"
              :class="{ 'rotate-90': !collapsedSections[section.label] }"
            />
          </span>
        </button>
        <template v-if="!showDetails || !collapsedSections[section.label]">
        <button
          v-if="lockSidebar"
          v-for="item in section.items"
          :key="'locked-' + item.href"
          type="button"
          @click="notifyLockedSidebar"
          :class="['nav-link w-full text-left opacity-50 cursor-not-allowed', { active: $page.url.startsWith(item.href) }, { 'justify-center': !showDetails }]"
          :title="!showDetails ? `${item.label} (Terkunci selama KBM aktif)` : 'Selesaikan sesi KBM terlebih dahulu'"
        >
          <span class="w-5 flex items-center justify-center flex-shrink-0"><NavIcon :name="item.icon" :size="16" /></span>
          <span v-if="showDetails" class="truncate">{{ item.label }}</span>
          <span v-if="showDetails" class="ml-auto text-slate-400"><NavIcon name="lock" :size="12" /></span>
        </button>
        <Link
          v-else
          v-for="item in section.items"
          :key="item.href"
          :href="item.href"
          :class="['nav-link', { active: $page.url.startsWith(item.href) }, { 'justify-center': !showDetails }]"
          :title="!showDetails ? item.label : ''"
        >
          <span class="w-5 flex items-center justify-center flex-shrink-0"><NavIcon :name="item.icon" :size="16" /></span>
          <span v-if="showDetails">{{ item.label }}</span>
          <span v-if="item.badge && showDetails" class="ml-auto bg-red-500 text-white text-[10px] font-bold px-1.5 py-0.5 rounded-full">
            {{ item.badge }}
          </span>
        </Link>
        </template>
      </template>
    </nav>

    <!-- User footer -->
    <div class="p-3 border-t border-slate-200 relative group" @click="showLogout = !showLogout">
      <div 
        :class="[
          'flex items-center rounded-xl hover:bg-slate-100 cursor-pointer transition-colors',
          !showDetails ? 'justify-center p-1.5' : 'gap-2.5 p-2.5'
        ]"
      >
        <div class="w-9 h-9 rounded-lg bg-gradient-to-br from-indigo-500 to-violet-600 flex items-center justify-center font-bold text-sm flex-shrink-0">
          {{ userInitial }}
        </div>
        <div v-if="showDetails" class="min-w-0">
          <div class="text-sm font-semibold text-slate-900 truncate">{{ $page.props.auth?.user?.name || 'Guest User' }}</div>
          <div class="text-xs text-slate-500">{{ roleLabel }}</div>
        </div>
        <button v-if="showDetails" class="ml-auto text-slate-600 group-hover:text-slate-600 text-lg transition-colors">
          <span class="transition-transform duration-200" :class="{'rotate-180': showLogout}">▴</span>
        </button>
      </div>
      
      <!-- Logout Dropdown -->
      <div :class="[
        'absolute bottom-full left-0 pb-2 w-full px-3 transition-all duration-200',
        showLogout ? 'opacity-100 pointer-events-auto translate-y-0' : 'opacity-0 pointer-events-none translate-y-2 lg:group-hover:opacity-100 lg:group-hover:pointer-events-auto lg:group-hover:translate-y-0'
      ]">
        <Link href="/logout" method="post" as="button" class="w-full text-center px-4 py-2.5 bg-red-500/10 hover:bg-red-500/20 text-red-400 text-xs font-bold rounded-xl border border-red-500/20 transition-colors shadow-lg shadow-red-500/5">
          <span v-if="showDetails" class="inline-flex items-center gap-2"><NavIcon name="logout" :size="15" /> Keluar (Logout)</span>
          <span v-else class="inline-flex items-center justify-center"><NavIcon name="logout" :size="15" /></span>
        </Link>
      </div>
    </div>
  </aside>

  <!-- Main content area -->
  <div 
    :class="[
      'flex flex-col min-h-screen transition-all duration-300 ml-0',
      isMinimized ? 'md:ml-20' : 'md:ml-64'
    ]"
  >
    <!-- Topbar -->
    <header class="sticky top-0 z-40 h-16 bg-[#f8fafc]/80 backdrop-blur-md border-b border-slate-200 flex items-center px-4 md:px-7 gap-4">
      <!-- Hamburger menu toggle -->
      <button 
        @click="mobileSidebarOpen = !mobileSidebarOpen" 
        class="md:hidden min-w-[44px] min-h-[44px] p-2 rounded-lg border border-slate-200 text-slate-600 hover:text-slate-900 hover:bg-slate-100 transition-colors inline-flex items-center justify-center"
        title="Buka Menu"
        aria-label="Buka Menu"
      >
        <NavIcon name="menu" :size="18" />
      </button>
      <div class="min-w-0 flex-1 md:flex-initial">
        <h1 class="text-sm md:text-base font-bold text-slate-900 truncate">{{ title }}</h1>
        <p class="text-xs text-slate-500 truncate">{{ subtitle }}</p>
      </div>
      <div class="ml-auto flex items-center gap-2 md:gap-3">
        <!-- Mode Badge hanya tampil di Admin; non-admin di Pro Mode hanya melihat jam KBM aktif -->
        <div v-if="$page.props.auth?.user?.role === 'ADMIN'" class="relative hidden md:block">
          <button
            v-if="isSimpleMode"
            type="button"
            @click="showModeHelp = !showModeHelp; showNotificationPanel = false"
            class="flex items-center gap-2 bg-emerald-500/10 border border-emerald-500/25 hover:bg-emerald-500/15 px-3 py-1.5 min-h-[44px] rounded-xl text-left transition-colors cursor-pointer"
            title="Mode Sederhana: Tampilan ringkas untuk guru. Klik untuk detail."
          >
            <span class="text-amber-500 inline-flex items-center"><NavIcon name="bolt" :size="14" /></span>
            <div class="flex flex-col justify-center">
              <span class="text-xs font-bold text-emerald-700 leading-tight">Mode Sederhana</span>
              <span class="text-[11px] text-slate-600 leading-tight">Tampilan ringkas untuk guru</span>
            </div>
            <NavIcon name="info" :size="14" class="text-slate-500 ml-0.5" />
          </button>
          <button
            v-else
            type="button"
            @click="showModeHelp = !showModeHelp; showNotificationPanel = false"
            class="flex items-center gap-2.5 bg-emerald-500/10 border border-emerald-500/25 hover:bg-emerald-500/15 px-3 py-1.5 min-h-[44px] rounded-xl text-left transition-colors cursor-pointer"
            title="Mode Pro / Expert: Jadwal jam pelajaran tetap & check-in aktif. Klik untuk detail."
          >
            <span class="text-emerald-500 inline-flex items-center"><NavIcon name="calendar" :size="15" /></span>
            <div class="flex flex-col justify-center">
              <span class="text-xs font-bold text-emerald-700 leading-tight">Mode Pro • {{ currentJpText }}</span>
              <span class="text-[11px] text-slate-600 leading-tight">Jadwal jam tetap &amp; check-in</span>
            </div>
            <NavIcon name="info" :size="14" class="text-slate-500 ml-0.5" />
          </button>

          <div
            v-if="showModeHelp"
            class="absolute right-0 mt-2 w-80 rounded-2xl border border-slate-200 bg-[#ffffff] p-4 shadow-xl z-50 text-sm space-y-2"
          >
            <div class="flex items-center justify-between gap-2">
              <span class="font-bold text-slate-900">Tentang Mode Sistem</span>
              <button type="button" @click="showModeHelp = false" class="p-1 text-slate-500 hover:text-slate-900 cursor-pointer" aria-label="Tutup">
                <NavIcon name="x" :size="14" />
              </button>
            </div>
            <p class="text-xs text-slate-600 leading-relaxed">
              <strong class="text-slate-900">Mode Sederhana:</strong> tampilan ringkas untuk guru — guru bebas memilih kelas &amp; mata pelajaran lalu mulai mengajar kapan saja tanpa terikat jam pelajaran.
            </p>
            <p class="text-xs text-slate-600 leading-relaxed">
              <strong class="text-slate-900">Mode Pro (Expert):</strong> menggunakan jadwal mingguan tetap, batas waktu check-in tiap jam pelajaran, dan piket terjadwal.
            </p>
          </div>
        </div>
        <div
          v-else-if="!isSimpleMode"
          class="hidden md:flex items-center gap-2 bg-emerald-500/10 border border-emerald-500/20 px-3 py-1.5 min-h-[44px] rounded-xl text-emerald-700"
        >
          <span class="text-emerald-500 inline-flex items-center"><NavIcon name="calendar" :size="15" /></span>
          <span class="text-xs font-bold leading-none tracking-tight">{{ currentJpText }}</span>
        </div>

        <!-- Jam Server Widget (Clickable if in local environment to override time) -->
        <button
          v-if="$page.props.app?.is_local_env"
          @click="openDevTimeModal"
          :class="[
            'hidden md:flex items-center gap-2.5 px-3 py-1.5 rounded-xl shadow-inner mr-2 border transition-all text-left cursor-pointer',
            $page.props.app?.is_mock_time 
              ? 'bg-amber-500/10 border-amber-500/40 hover:bg-amber-500/20 text-amber-400 font-bold' 
              : 'bg-[#f1f5f9]/80 border-slate-200 hover:bg-slate-100 text-white'
          ]"
          title="Klik untuk memanipulasi waktu (Dev Mode)"
        >
          <span class="text-indigo-500 inline-flex items-center"><NavIcon name="clock" :size="15" /></span>
          <div class="flex flex-col justify-center">
            <span class="text-[9px] font-bold uppercase tracking-widest leading-none mb-0.5" :class="$page.props.app?.is_mock_time ? 'text-amber-500' : 'text-slate-500'">
              {{ $page.props.app?.is_mock_time ? 'Simulasi Jam' : 'Jam Server' }}
            </span>
            <span class="text-sm font-mono font-bold leading-none tracking-tight">{{ serverTimeString }}</span>
          </div>
        </button>
        <div
          v-else
          class="hidden md:flex items-center gap-2.5 bg-[#f1f5f9]/80 border border-slate-200 px-3 py-1.5 rounded-xl shadow-inner mr-2"
        >
          <span class="text-indigo-500 inline-flex items-center"><NavIcon name="clock" :size="15" /></span>
          <div class="flex flex-col justify-center">
            <span class="text-[9px] font-bold text-slate-500 uppercase tracking-widest leading-none mb-0.5">Jam Server</span>
            <span class="text-sm font-mono font-bold text-slate-900 leading-none tracking-tight">{{ serverTimeString }}</span>
          </div>
        </div>

        <slot name="topbar-actions" />
        <div class="hidden sm:flex items-center gap-1.5 bg-green-500/10 border border-green-500/20 px-3 py-1.5 rounded-full text-xs font-semibold text-green-400">
          <span class="w-1.5 h-1.5 rounded-full bg-green-400 animate-pulse"></span>
          Live
        </div>
        <!-- Topbar Urgent Notification Bell -->
        <div class="relative">
          <button
            type="button"
            @click="showNotificationPanel = !showNotificationPanel; showModeHelp = false"
            class="relative min-w-[44px] min-h-[44px] px-2.5 rounded-xl border border-slate-200 flex items-center justify-center text-slate-600 hover:text-slate-900 hover:bg-slate-100 transition-colors cursor-pointer"
            :title="teacherNotifications.length > 0 ? `${teacherNotifications.length} hal perlu tindakan` : 'Notifikasi'"
            aria-label="Notifikasi"
          >
            <NavIcon name="bell" :size="18" />
            <span
              v-if="teacherNotifications.length > 0"
              class="absolute -top-1 -right-1 min-w-[18px] h-[18px] px-1 rounded-full bg-amber-500 text-slate-950 text-[11px] font-bold flex items-center justify-center tabular-nums"
            >
              {{ teacherNotifications.length > 9 ? '9+' : teacherNotifications.length }}
            </span>
          </button>

          <div
            v-if="showNotificationPanel"
            class="absolute right-0 mt-2 w-80 sm:w-96 rounded-2xl border border-slate-200 bg-[#ffffff] shadow-2xl z-50 overflow-hidden"
          >
            <div class="px-4 py-3 border-b border-slate-200 bg-slate-100 flex items-center justify-between">
              <span class="text-sm font-bold text-slate-900">Perlu Tindakan Anda</span>
              <button type="button" @click="showNotificationPanel = false" class="p-1 text-slate-500 hover:text-slate-900 cursor-pointer" aria-label="Tutup Notifikasi">
                <NavIcon name="x" :size="14" />
              </button>
            </div>
            <div v-if="teacherNotifications.length === 0" class="p-5 text-center text-sm text-slate-600">
              Semua sudah beres. Belum ada tugas atau materi mendesak saat ini.
            </div>
            <div v-else class="max-h-96 overflow-y-auto divide-y divide-slate-200">
              <Link
                v-for="notif in teacherNotifications"
                :key="notif.id"
                :href="notif.href"
                @click="showNotificationPanel = false"
                class="block p-3.5 hover:bg-slate-100 transition-colors"
              >
                <div class="flex items-start justify-between gap-2">
                  <div class="min-w-0">
                    <div class="text-sm font-semibold text-slate-900 leading-snug">{{ notif.title }}</div>
                    <div class="text-xs text-slate-600 mt-0.5 leading-snug">{{ notif.description }}</div>
                  </div>
                  <span
                    class="shrink-0 px-2 py-1 rounded-lg text-[11px] font-bold"
                    :class="notif.severity === 'urgent'
                      ? 'bg-amber-500/15 text-amber-700'
                      : notif.severity === 'warning'
                        ? 'bg-amber-500/10 text-amber-700'
                        : 'bg-indigo-500/10 text-indigo-600'"
                  >
                    {{ notif.cta }}
                  </span>
                </div>
              </Link>
            </div>
          </div>
        </div>
      </div>
    </header>

    <!-- Page content -->
    <main class="flex-1 p-7 relative">
      <!-- Pengingat Admin: Semester Kalender vs Semester Aktif -->
      <div
        v-if="showAdminSemesterReminder"
        class="mb-5 rounded-2xl border border-amber-500/40 bg-amber-500/10 px-4 py-3.5 flex flex-col sm:flex-row sm:items-center justify-between gap-3"
      >
        <div class="text-xs text-slate-900">
          <div class="font-extrabold text-amber-600 flex items-center gap-1.5">
            <NavIcon name="calendar" :size="15" />
            <span>Pengingat Pergantian Semester Aktif</span>
          </div>
          <p class="mt-0.5 text-slate-700">
            Kalender saat ini sudah memasuki periode <strong>Semester {{ expectedSemesterLabel }} ({{ $page.props.app?.settings?.expected_academic_year }})</strong>, sedangkan sistem masih aktif di <strong>Semester {{ activeSemesterLabel }}</strong>.
          </p>
        </div>
        <div class="flex items-center gap-2 shrink-0">
          <button
            type="button"
            @click="switchToExpectedSemester"
            :disabled="isSwitchingSemester"
            class="px-3.5 py-2 rounded-xl text-xs font-bold bg-amber-500 hover:bg-amber-400 text-slate-950 transition-all cursor-pointer disabled:opacity-50"
          >
            {{ isSwitchingSemester ? 'Memproses...' : `Pindahkan ke Semester ${expectedSemesterLabel}` }}
          </button>
          <button
            type="button"
            @click="semesterBannerDismissed = true"
            class="px-3 py-2 rounded-xl text-xs font-semibold border border-slate-300 text-slate-600 hover:bg-slate-100 cursor-pointer"
          >
            Nanti Saja
          </button>
        </div>
      </div>

      <!-- Pengingat Tenang: Masih Memakai Password Bawaan -->
      <div
        v-if="$page.props.auth?.user?.must_change_password"
        class="mb-5 rounded-2xl border border-amber-400/60 bg-amber-500/10 px-4 py-3.5 flex flex-col sm:flex-row sm:items-center justify-between gap-3"
      >
        <div class="text-sm text-slate-900">
          <div class="font-bold text-amber-700 flex items-center gap-2">
            <NavIcon name="alert" :size="16" />
            <span>Password Anda Masih Bawaan</span>
          </div>
          <p class="mt-1 text-sm text-slate-700">
            <template v-if="$page.props.auth?.user?.role === 'STUDENT'">
              Password Anda masih bawaan (NISN / NIS). Ganti sekarang agar akun aman.
            </template>
            <template v-else>
              Password Anda masih bawaan (nomor HP). Ganti sekarang agar akun aman.
            </template>
          </p>
        </div>
        <button
          type="button"
          @click="openChangePasswordModal"
          class="min-h-[44px] px-4 py-2.5 rounded-xl text-sm font-bold bg-amber-500 hover:bg-amber-400 text-slate-950 shrink-0 cursor-pointer transition-colors"
        >
          Ganti Password
        </button>
      </div>

      <slot />
    </main>
  </div>

  <!-- Modal Ganti Password Akun -->
  <div v-if="showChangePasswordModal" class="fixed inset-0 bg-black/70 backdrop-blur-sm z-[9999] flex items-center justify-center p-4">
    <form @submit.prevent="submitChangePassword" class="bg-[#ffffff] border border-slate-200 rounded-2xl w-full max-w-md overflow-hidden shadow-2xl">
      <div class="px-5 py-4 bg-rose-600 text-white flex items-center justify-between">
        <h3 class="font-bold text-sm flex items-center gap-2">
          <span class="inline-flex items-center gap-2"><NavIcon name="lock" :size="16" /> Ganti Password Akun {{ $page.props.auth?.user?.role === 'STUDENT' ? 'Siswa' : 'Guru' }}</span>
        </h3>
        <button type="button" @click="showChangePasswordModal = false" class="text-white/80 hover:text-white font-bold text-lg cursor-pointer">×</button>
      </div>
      <div class="p-5 space-y-3.5">
        <p class="text-xs text-slate-600">
          Buat password baru minimal 6 karakter yang <strong>berbeda</strong> dari {{ $page.props.auth?.user?.role === 'STUDENT' ? 'NISN / NIS' : 'Nomor HP/WA' }} Anda.
        </p>
        <div>
          <label class="block text-xs font-bold text-slate-700 mb-1">Password Baru *</label>
          <div class="relative">
            <input
              v-model="changePasswordForm.new_password"
              :type="showNewPass ? 'text' : 'password'"
              required
              minlength="6"
              placeholder="Minimal 6 karakter"
              class="w-full bg-slate-100 border border-slate-200 rounded-xl px-3 py-2.5 pr-10 text-sm text-slate-900 outline-none focus:border-rose-500"
            />
            <button type="button" @click="showNewPass = !showNewPass" class="absolute right-3 top-1/2 -translate-y-1/2 text-xs text-slate-500 hover:text-slate-900 cursor-pointer">
              <NavIcon :name="showNewPass ? 'eye-off' : 'eye'" :size="15" />
            </button>
          </div>
          <p v-if="changePasswordForm.new_password && changePasswordForm.new_password.length < 6" class="text-rose-500 text-[11px] mt-1">
            Minimal 6 karakter.
          </p>
          <p v-else-if="changePasswordForm.new_password.length >= 6" class="text-emerald-600 text-[11px] mt-1">
            Panjang password memenuhi syarat.
          </p>
          <p v-if="changePasswordForm.errors.new_password" class="text-rose-500 text-xs mt-1">{{ changePasswordForm.errors.new_password }}</p>
        </div>
        <div>
          <label class="block text-xs font-bold text-slate-700 mb-1">Ulangi / Konfirmasi Password Baru *</label>
          <div class="relative">
            <input
              v-model="changePasswordForm.new_password_confirmation"
              :type="showConfirmPass ? 'text' : 'password'"
              required
              minlength="6"
              placeholder="Ketik ulang password baru"
              class="w-full bg-slate-100 border rounded-xl px-3 py-2.5 pr-10 text-sm text-slate-900 outline-none"
              :class="passwordMismatch ? 'border-rose-500' : (passwordsMatch ? 'border-emerald-500' : 'border-slate-200 focus:border-rose-500')"
            />
            <button type="button" @click="showConfirmPass = !showConfirmPass" class="absolute right-3 top-1/2 -translate-y-1/2 text-slate-500 hover:text-slate-900 cursor-pointer flex items-center">
              <NavIcon :name="showConfirmPass ? 'eye-off' : 'eye'" :size="15" />
            </button>
          </div>
          <p v-if="passwordMismatch" class="text-rose-500 text-[11px] mt-1 font-semibold">
            Konfirmasi password tidak sama dengan password baru.
          </p>
          <p v-else-if="passwordsMatch" class="text-emerald-600 text-[11px] mt-1 font-semibold">
            Kedua kolom password cocok.
          </p>
        </div>
      </div>
      <div class="px-5 py-3.5 border-t border-slate-200 bg-slate-100 flex justify-end gap-2">
        <button type="button" @click="showChangePasswordModal = false" class="px-4 py-2 rounded-xl text-xs font-bold border border-slate-200 text-slate-600 cursor-pointer">Batal</button>
        <button type="submit" :disabled="changePasswordForm.processing || !passwordsMatch" class="px-4 py-2 rounded-xl text-xs font-bold bg-rose-600 hover:bg-rose-500 text-white cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed">
          {{ changePasswordForm.processing ? 'Menyimpan...' : 'Simpan Password Baru' }}
        </button>
      </div>
    </form>
  </div>

  <!-- Dev Time Override Modal -->
  <div v-if="showDevTimeModal" class="fixed inset-0 bg-black/70 backdrop-blur-md z-[9999] flex items-center justify-center p-4">
    <div class="bg-[#ffffff] border border-slate-200 rounded-2xl w-full max-w-md overflow-hidden shadow-2xl">
      <!-- Modal Header -->
      <div class="px-6 py-4 bg-indigo-600 text-white flex items-center justify-between">
        <h3 class="font-bold text-base flex items-center gap-2">
          <NavIcon name="clock" :size="18" /> Dev Time Manipulator
        </h3>
        <button @click="showDevTimeModal = false" class="text-white/80 hover:text-white cursor-pointer p-1 rounded-lg hover:bg-white/10">
          <NavIcon name="x" :size="16" />
        </button>
      </div>

      <!-- Modal Body -->
      <div class="p-6 space-y-4">
        <p class="text-xs text-slate-600">
          Gunakan fitur ini untuk memanipulasi waktu pada sistem (Carbon / Jam Server) untuk menguji jadwal KBM, absensi, ujian live, atau fitur berbasis waktu lainnya.
        </p>

        <!-- Status & Current Mock Info -->
        <div class="bg-slate-100 border border-slate-200 rounded-xl p-3.5 space-y-2">
          <div class="flex justify-between items-center text-xs">
            <span class="text-slate-500">Status Waktu:</span>
            <span v-if="$page.props.app?.is_mock_time" class="px-2 py-0.5 bg-amber-500/15 text-amber-600 border border-amber-500/25 font-semibold rounded-full text-[10px]">
              Simulasi Aktif
            </span>
            <span v-else class="text-emerald-600 font-semibold">
              Waktu Sistem Riil
            </span>
          </div>
          <div class="flex justify-between items-center text-xs">
            <span class="text-slate-500">Waktu Sekarang:</span>
            <span class="font-mono tabular-nums text-slate-900 font-semibold">{{ $page.props.app?.current_time }}</span>
          </div>
        </div>

        <!-- Time Picker Form (24 Hour Format Dropdown) -->
        <div class="space-y-1.5">
          <label class="text-xs font-semibold text-slate-600">Pilih Tanggal & Jam Baru (Format 24 Jam):</label>
          <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
            <!-- Date input -->
            <div class="sm:col-span-1">
              <input 
                type="date" 
                v-model="pickerDate"
                class="w-full bg-slate-100 border border-slate-200 rounded-xl px-3 py-2 text-sm text-slate-900 focus:outline-none focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500 tabular-nums"
              />
            </div>
            <!-- Hour select -->
            <div class="flex items-center gap-1 sm:col-span-1">
              <select 
                v-model="pickerHour"
                class="w-full bg-slate-100 border border-slate-200 rounded-xl px-3 py-2 text-sm text-slate-900 focus:outline-none focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500 font-mono tabular-nums"
              >
                <option v-for="h in 24" :key="h-1" :value="String(h-1).padStart(2, '0')" class="bg-[#ffffff]">
                  {{ String(h-1).padStart(2, '0') }}
                </option>
              </select>
              <span class="text-slate-500 font-bold">:</span>
            </div>
            <!-- Minute select -->
            <div class="sm:col-span-1">
              <select 
                v-model="pickerMinute"
                class="w-full bg-slate-100 border border-slate-200 rounded-xl px-3 py-2 text-sm text-slate-900 focus:outline-none focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500 font-mono tabular-nums"
              >
                <option v-for="m in 60" :key="m-1" :value="String(m-1).padStart(2, '0')" class="bg-[#ffffff]">
                  {{ String(m-1).padStart(2, '0') }}
                </option>
              </select>
            </div>
          </div>
        </div>

        <!-- Quick Shortcuts -->
        <div class="space-y-1.5">
          <label class="text-[10px] font-bold text-slate-500 uppercase tracking-wider block">Jalan Pintas Cepat:</label>
          <div class="grid grid-cols-3 gap-2">
            <button 
              type="button"
              @click="setQuickTime('kbm-pagi')" 
              class="px-2 py-1.5 bg-slate-100 hover:bg-slate-200/70 text-[11px] text-slate-700 rounded-lg border border-slate-200 cursor-pointer text-center font-medium transition-colors tabular-nums"
            >
              07:30 Pagi
            </button>
            <button 
              type="button"
              @click="setQuickTime('kbm-siang')" 
              class="px-2 py-1.5 bg-slate-100 hover:bg-slate-200/70 text-[11px] text-slate-700 rounded-lg border border-slate-200 cursor-pointer text-center font-medium transition-colors tabular-nums"
            >
              13:00 Siang
            </button>
            <button 
              type="button"
              @click="setQuickTime('besok')" 
              class="px-2 py-1.5 bg-slate-100 hover:bg-slate-200/70 text-[11px] text-slate-700 rounded-lg border border-slate-200 cursor-pointer text-center font-medium transition-colors tabular-nums"
            >
              Besok 08:00
            </button>
          </div>
        </div>
      </div>

      <!-- Bersihkan Data Berjalan (khusus Admin, khusus mode development) -->
      <div v-if="$page.props.auth?.user?.role === 'ADMIN'" class="px-6 pb-5">
        <div class="rounded-xl border border-rose-500/40 p-4 space-y-3" style="background: var(--card)">
          <div class="text-xs font-black text-rose-500">Bersihkan Data Berjalan (Dev Only)</div>
          <p class="text-[11px] text-slate-600">
            Menghapus data transaksi hasil simulasi (bukan data master seperti guru, kelas, mapel, siswa, CP-TP, jadwal). Tidak tersedia di production.
          </p>
          <label v-for="g in clearGroupOptions" :key="g.key" class="flex items-start gap-2 cursor-pointer">
            <input type="checkbox" :value="g.key" v-model="clearForm.groups" class="mt-0.5 accent-rose-600" />
            <span class="text-[11px] font-semibold text-slate-900">{{ g.label }}</span>
          </label>
          <div class="flex items-center gap-2">
            <input
              v-model="clearForm.confirm"
              type="text"
              placeholder="Ketik HAPUS"
              class="flex-1 bg-[#f8fafc] border border-slate-200 rounded-lg px-3 py-1.5 text-xs font-mono text-slate-900 placeholder-slate-500 outline-none focus:border-rose-500"
            />
            <button
              type="button"
              @click="submitClearRunningData"
              :disabled="clearForm.processing || clearForm.confirm !== 'HAPUS' || clearForm.groups.length === 0"
              class="px-3 py-1.5 bg-rose-600 hover:bg-rose-500 text-white text-xs font-bold rounded-lg disabled:opacity-40 disabled:cursor-not-allowed"
            >
              {{ clearForm.processing ? 'Menghapus...' : 'Bersihkan' }}
            </button>
          </div>
          <div v-if="clearForm.errors.confirm || clearForm.errors.groups" class="text-[11px] font-semibold text-rose-500">
            {{ clearForm.errors.confirm || clearForm.errors.groups }}
          </div>
        </div>
      </div>

      <!-- Modal Footer -->
      <div class="px-6 py-4 bg-slate-100 border-t border-slate-200 flex gap-3">
        <button 
          v-if="$page.props.app?.is_mock_time" 
          type="button"
          @click="resetDevTime"
          class="px-4 py-2 bg-red-500/10 hover:bg-red-500/20 text-red-400 border border-red-500/20 text-xs font-bold rounded-xl cursor-pointer transition-colors"
        >
          Reset Waktu
        </button>
        <button 
          type="button"
          @click="submitDevTime"
          class="ml-auto px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold rounded-xl cursor-pointer transition-colors shadow-lg shadow-indigo-600/30"
        >
          Terapkan
        </button>
        <button 
          type="button"
          @click="showDevTimeModal = false"
          class="px-4 py-2 bg-slate-100 hover:bg-slate-100 text-slate-600 hover:text-slate-900 text-xs font-bold rounded-xl cursor-pointer transition-colors"
        >
          Batal
        </button>
      </div>
    </div>
  </div>

  <!-- Global Toast Notification -->
  <transition
    enter-active-class="transition ease-out duration-300"
    enter-from-class="transform opacity-0 translate-y-2 translate-x-2"
    enter-to-class="transform opacity-100 translate-y-0 translate-x-0"
    leave-active-class="transition ease-in duration-200"
    leave-from-class="transform opacity-100 translate-y-0 translate-x-0"
    leave-to-class="transform opacity-0 translate-y-2 translate-x-2"
  >
    <div v-if="toastMessage" :class="[
      'fixed top-20 right-6 text-white px-5 py-3 rounded-xl shadow-2xl z-[9999] flex items-center gap-3 border backdrop-blur-md',
      toastType === 'success' ? 'bg-emerald-500/90 border-emerald-400/50' : 
      toastType === 'error' ? 'bg-rose-500/90 border-rose-400/50' :
      toastType === 'warning' ? 'bg-amber-500/90 border-amber-400/50' : 'bg-blue-500/90 border-blue-400/50'
    ]">
      <span class="text-xl">
        <NavIcon :name="toastType === 'success' ? 'check' : toastType === 'error' ? 'alert' : toastType === 'warning' ? 'bell' : 'info'" :size="16" />
      </span>
      <span class="font-bold text-sm">{{ toastMessage }}</span>
    </div>
  </transition>
</template>

<script setup>
import { Link, usePage, useForm, router } from '@inertiajs/vue3';
import NavIcon from '@/Components/NavIcon.vue';
import { computed, ref, onMounted, onUnmounted, watch } from 'vue';

const props = defineProps({
  title: { type: String, default: 'Dashboard' },
  subtitle: { type: String, default: '' },
  navigation: { type: Array, default: () => [] },
  lockSidebar: { type: Boolean, default: false },
});

const page = usePage();
const isSimpleMode = computed(() => !!(page.props.app?.settings?.simple_mode || page.props.app?.settings?.operation_mode === 'SIMPLE'));
const teacherNotifications = computed(() => page.props.auth?.notifications || []);
const showNotificationPanel = ref(false);
const showModeHelp = ref(false);
const semesterBannerDismissed = ref(false);
const isSwitchingSemester = ref(false);
const showAdminSemesterReminder = computed(() => {
  return page.url.startsWith('/admin')
    && !semesterBannerDismissed.value
    && !!page.props.app?.settings?.semester_mismatch;
});
const expectedSemesterLabel = computed(() => page.props.app?.settings?.expected_semester === 'GENAP' ? 'Genap' : 'Ganjil');
const activeSemesterLabel = computed(() => page.props.app?.settings?.active_semester === 'GENAP' ? 'Genap' : 'Ganjil');
const switchToExpectedSemester = () => {
  const targetSem = page.props.app?.settings?.expected_semester;
  const targetYear = page.props.app?.settings?.expected_academic_year;
  if (!targetSem || isSwitchingSemester.value) return;
  if (!confirm(`Pindahkan semester aktif sistem ke Semester ${expectedSemesterLabel.value} (${targetYear}) sekarang?`)) return;
  isSwitchingSemester.value = true;
  router.post('/admin/kurikulum-setting/quick-semester', {
    active_semester: targetSem,
    academic_year: targetYear,
  }, {
    preserveScroll: true,
    onFinish: () => { isSwitchingSemester.value = false; },
  });
};

const showChangePasswordModal = ref(false);
const showNewPass = ref(false);
const showConfirmPass = ref(false);
const changePasswordForm = useForm({
  new_password: '',
  new_password_confirmation: '',
});
const passwordMismatch = computed(() => {
  return changePasswordForm.new_password_confirmation.length > 0
    && changePasswordForm.new_password !== changePasswordForm.new_password_confirmation;
});
const passwordsMatch = computed(() => {
  return changePasswordForm.new_password.length >= 6
    && changePasswordForm.new_password === changePasswordForm.new_password_confirmation;
});
const openChangePasswordModal = () => {
  changePasswordForm.reset();
  changePasswordForm.clearErrors();
  showNewPass.value = false;
  showConfirmPass.value = false;
  showChangePasswordModal.value = true;
};
const submitChangePassword = () => {
  const endpoint = page.props.auth?.user?.role === 'STUDENT' ? '/siswa/ganti-password' : '/guru/ganti-password';
  changePasswordForm.post(endpoint, {
    preserveScroll: true,
    onSuccess: () => { showChangePasswordModal.value = false; },
  });
};

const resolvedNavigation = computed(() => {
  const url = page.url;
  const simple = isSimpleMode.value;
  
  if (url.startsWith('/admin')) {
    return [
      {
        label: 'Utama',
        items: [
          { href: '/admin/dashboard', icon: 'dashboard', label: 'Dashboard' },
        ],
      },
      {
        label: 'Data Master',
        items: [
          { href: '/admin/guru', icon: 'teachers', label: 'Master Guru' },
          { href: '/admin/kelas', icon: 'classes', label: 'Master Kelas' },
          { href: '/admin/mapel', icon: 'books', label: 'Master Mapel & KKM' },
          { href: '/admin/siswa', icon: 'users', label: 'Data Siswa' },
          { href: '/admin/wali-kelas', icon: 'user', label: 'Wali Kelas & CCTV' },
          { href: '/admin/users', icon: 'shield', label: 'Manajemen User' },
        ],
      },
      {
        label: simple ? 'Kurikulum & Pengaturan' : 'Kurikulum & Jadwal',
        items: [
          { href: '/admin/kurikulum-kelas', icon: simple ? 'teachers' : 'compass', label: simple ? 'Alokasi Mengajar' : 'Alokasi Mengajar & Kelas' },
          { href: '/admin/perangkat-pembelajaran', icon: 'compass', label: 'Perangkat Pembelajaran' },
          { href: '/admin/kurikulum-setting', icon: 'settings', label: 'Mode & Kurikulum' },
          ...(!simple ? [
            { href: '/admin/timetable', icon: 'calendar', label: 'Jadwal Pelajaran' },
            { href: '/admin/jadwal-jp', icon: 'clock', label: 'Jadwal Jam (JP)' },
          ] : []),
          { href: '/admin/grade-config', icon: 'scale', label: 'Kebijakan Nilai & Rapor' },
          { href: '/admin/tahun-ajaran', icon: 'sync', label: 'Tahun Ajaran' },
        ],
      },
      {
        label: 'Operasional Sekolah',
        items: [
          ...(!simple ? [{ href: '/admin/piket', icon: 'badge', label: 'Manajemen Piket' }] : []),
          { href: '/admin/events', icon: 'sparkles', label: 'Event & Libur' },
          { href: '/admin/timeline', icon: 'calendar', label: 'Timeline Akademik' },
          ...(!simple ? [{ href: '/admin/kuesioner', icon: 'star', label: 'Kuesioner Kinerja' }] : []),
          { href: '/admin/izin-guru', icon: 'heart', label: 'Izin & Sakit Guru' },
          { href: '/admin/reset-requests', icon: 'key', label: 'Reset Password Guru' },
        ],
      },
      {
        label: 'Laporan',
        items: [
          { href: '/admin/monitoring-pembelajaran', icon: 'target', label: 'Monitoring CP-TP & Nilai' },
          { href: '/admin/perkembangan-giapapp', icon: 'bolt', label: 'Perkembangan GiapApp' },
          { href: '/admin/laporan-performa', icon: 'award', label: simple ? 'Rekap Mengajar & Honor' : 'Laporan Performa' },
          { href: '/admin/jurnal', icon: 'journal', label: 'Jurnal Tatap Muka' },
          { href: '/admin/monitoring-nilai', icon: 'chart', label: 'Monitoring Nilai' },
          { href: '/admin/rapor', icon: 'clipboard', label: 'Ekspor & Cetak Rapor' },
          { href: '/admin/rapor/kelengkapan', icon: 'filecheck', label: 'Kelengkapan & Edit Rapor' },
          {
            href: '/admin/laporan-kehadiran',
            icon: 'alert',
            label: 'Kehadiran Siswa',
            badge: page.props.auth?.user?.anomaly_count > 0 ? String(page.props.auth.user.anomaly_count) : null,
          },
          { href: '/admin/kehadiran-guru', icon: 'calendar', label: 'Kehadiran Guru' },
          ...(!simple ? [
            { href: '/admin/kepatuhan-guru', icon: 'clipboard', label: 'Kepatuhan KBM' },
            { href: '/admin/laporan-kasus-siswa', icon: 'bolt', label: 'Laporan Kasus' },
          ] : []),
        ],
      },
    ];
  } else if (url.startsWith('/guru') || url.startsWith('/walikelas')) {
    const guruMenu = simple
      ? [
          {
            label: 'Mengajar',
            items: [
              { href: '/guru/dashboard', icon: 'dashboard', label: 'Mengajar Hari Ini' },
              { href: '/guru/perangkat-pembelajaran', icon: 'compass', label: 'Materi & Tugas' },
              { href: '/guru/riwayat-jurnal', icon: 'history', label: 'Riwayat Mengajar' },
            ],
          },
          {
            label: 'Penilaian',
            items: [
              { href: '/guru/nilai-akhir', icon: 'clipboard', label: 'Nilai & Rapor' },
              { href: '/guru/bank-soal', icon: 'doc', label: 'Bank Soal & Ujian Live' },
            ],
          },
          {
            label: 'Lainnya',
            items: [
              { href: '/guru/izin-sakit', icon: 'heart', label: 'Pengajuan Sakit / Izin' },
              ...(page.props.auth?.user?.can_monitor_curriculum ? [
                { href: '/guru/monitoring-kurikulum', icon: 'target', label: 'Monitoring Kurikulum' },
              ] : []),
            ],
          },
        ]
      : [
          {
            label: 'KBM (Kegiatan Belajar Mengajar)',
            items: [
              { href: '/guru/dashboard', icon: 'dashboard', label: 'Dashboard' },
              { href: '/guru/jadwal', icon: 'calendar', label: 'Jadwal Mengajar' },
              { href: '/guru/penilaian-sejawat', icon: 'handshake', label: 'Penilaian Rekan Sejawat' },
              { href: '/guru/materi', icon: 'folder', label: 'Materi Pembelajaran' },
              { href: '/guru/izin-sakit', icon: 'heart', label: 'Pengajuan Sakit / Izin' },
              { href: '/guru/riwayat-jurnal', icon: 'history', label: 'Riwayat Jurnal Mengajar' },
            ],
          },
          {
            label: 'Tugas Khusus',
            items: [
              { href: '/guru/tugas-piket', icon: 'badge', label: 'Tugas Piket Harian' },
            ],
          },
          {
            label: 'Perangkat & Penilaian',
            items: [
              { href: '/guru/perangkat-pembelajaran', icon: 'compass', label: 'Perangkat Pembelajaran' },
              { href: '/guru/bank-soal', icon: 'doc', label: 'Bank Soal & Ujian Live' },
              { href: '/guru/nilai-akhir', icon: 'clipboard', label: 'Kelola Nilai & Rapor' },
              { href: '/guru/rapor-preview', icon: 'filecheck', label: 'Rapor Preview' },
              ...(page.props.auth?.user?.can_monitor_curriculum ? [
                { href: '/guru/monitoring-kurikulum', icon: 'target', label: 'Monitoring Kurikulum' },
              ] : []),
            ],
          },
        ];

    if (page.props.auth?.user?.is_walikelas) {
      guruMenu.push({
        label: 'Wali Kelas',
        items: [
          { href: '/walikelas/dashboard', icon: 'home', label: 'Dashboard Kelas' },
          { href: '/walikelas/monitoring-pembelajaran', icon: 'target', label: 'Monitoring Pembelajaran & Nilai' },
          { href: '/walikelas/perkembangan-giapapp', icon: 'bolt', label: 'Perkembangan GiapApp' },
          { href: '/walikelas/tugas', icon: 'folder', label: 'Rekap Tugas Kelas' },
          {
            href: '/walikelas/absen-harian',
            icon: 'clipboard',
            label: 'Absen Harian & Petugas',
            badge: page.props.auth?.user?.anomaly_count > 0 ? String(page.props.auth.user.anomaly_count) : null,
          },
          { href: '/walikelas/jurnal', icon: 'journal', label: 'Jurnal KBM Kelas' },
          { href: '/walikelas/pembinaan', icon: 'bolt', label: 'Pembinaan & SP Siswa' },
          { href: '/walikelas/p5-assessment', icon: 'sprout', label: 'Asesmen P5' },
          { href: '/walikelas/rapor-kelengkapan', icon: 'filecheck', label: 'Kelengkapan & Cetak Rapor' },
          { href: '/walikelas/reset-requests', icon: 'key', label: 'Reset Password' },
        ],
      });
    }

    return guruMenu;
  } else if (url.startsWith('/siswa')) {
    return [
      {
        label: 'Akademik',
        items: [
          { href: '/siswa/dashboard', icon: 'home', label: 'Beranda' },
          { href: '/siswa/tugas', icon: 'compass', label: 'Alur Belajar & Tugas' },
          ...(page.props.auth?.user?.is_petugas_absen ? [
            { href: '/siswa/absen-harian', icon: 'clipboard', label: 'Input Absen Kelas', badge: 'Petugas' },
          ] : []),
          { href: '/siswa/ujian-live', icon: 'doc', label: 'Ujian Live', badge: 'Asesmen' },
          ...(!simple ? [
            { href: '/siswa/scan-qr', icon: 'camera', label: 'Scan QR Presensi', badge: 'Live' },
            { href: '/siswa/materi', icon: 'folder', label: 'Materi Tambahan' },
            { href: '/siswa/jadwal', icon: 'calendar', label: 'Jadwal Kelas' },
          ] : []),
        ],
      },
      {
        label: 'Laporan',
        items: [
          { href: '/siswa/nilai', icon: 'dashboard', label: 'Nilai & Capaian' },
          ...(!simple ? [{ href: '/siswa/kuesioner', icon: 'doc', label: 'Evaluasi Pembelajaran' }] : []),
        ],
      },
    ];
  }
  
  return props.navigation;
});

const isMinimized = ref(false);
const mobileSidebarOpen = ref(false);
const showLogout = ref(false);
const showDetails = computed(() => {
  return !isMinimized.value || mobileSidebarOpen.value;
});
const serverTime = ref(new Date());
let timer = null;

// Close sidebar and topbar popovers when navigating
watch(() => page.url, () => {
  mobileSidebarOpen.value = false;
  showNotificationPanel.value = false;
  showModeHelp.value = false;
});

let timePollInterval = null;

onMounted(() => {
  if (page.props.app?.current_time) {
    serverTime.value = new Date(page.props.app.current_time);
  }
  
  timer = setInterval(() => {
    serverTime.value = new Date(serverTime.value.getTime() + 1000);
  }, 1000);

  // Poll simulated time if in local/dev environment
  if (page.props.app?.is_local_env) {
    timePollInterval = setInterval(async () => {
      try {
        const response = await fetch('/dev/time/current');
        if (response.ok) {
          const data = await response.json();
          const newTime = new Date(data.current_time.replace(' ', 'T'));
          const diff = Math.abs(serverTime.value.getTime() - newTime.getTime());
          
          if (diff > 5000 || page.props.app?.is_mock_time !== data.is_mock_time) {
            serverTime.value = newTime;
            router.reload({ preserveScroll: true });
          }
        }
      } catch (e) {
        // Catch network errors silently during dev server restarts
      }
    }, 2000);
  }

  // Load minimized state from storage
  const stored = localStorage.getItem('sidebar-minimized');
  if (stored) {
    isMinimized.value = stored === 'true';
  }
  try {
    const storedSections = localStorage.getItem('sidebar-collapsed-sections');
    if (storedSections) {
      collapsedSections.value = JSON.parse(storedSections) || {};
    }
  } catch {}
});

const collapsedSections = ref({});
const toggleSection = (label) => {
  collapsedSections.value = {
    ...collapsedSections.value,
    [label]: !collapsedSections.value[label],
  };
  localStorage.setItem('sidebar-collapsed-sections', JSON.stringify(collapsedSections.value));
};

const toggleSidebar = () => {
  isMinimized.value = !isMinimized.value;
  localStorage.setItem('sidebar-minimized', isMinimized.value);
};

onUnmounted(() => {
  if (timer) clearInterval(timer);
  if (timePollInterval) clearInterval(timePollInterval);
});

const serverTimeString = computed(() => {
  return serverTime.value.toLocaleTimeString('id-ID', { hour12: false, hour: '2-digit', minute: '2-digit', second: '2-digit' }).replace(/\./g, ':');
});

const currentJpText = computed(() => {
  const schedules = page.props.app?.today_schedules;
  if (!schedules || schedules.length === 0) return 'Tidak ada KBM';
  
  const now = serverTime.value;
  const currentMinutes = now.getHours() * 60 + now.getMinutes();

  const activeSchedules = schedules.filter(s => {
    if (!s.waktu_mulai || !s.waktu_selesai) return false;
    const [hStart, mStart] = s.waktu_mulai.split(':');
    const [hEnd, mEnd] = s.waktu_selesai.split(':');
    const startMins = parseInt(hStart) * 60 + parseInt(mStart);
    const endMins = parseInt(hEnd) * 60 + parseInt(mEnd);
    return currentMinutes >= startMins && currentMinutes < endMins;
  });

  if (activeSchedules.length > 0) {
    return activeSchedules.map(s => {
      let title = s.is_kbm ? `Jam ke-${s.jam_ke}` : s.keterangan;
      return `${title} (${s.shift === 'PAGI' ? 'Pagi' : 'Siang'})`;
    }).join(' • ');
  }
  
  return 'Sedang Tidak Ada KBM';
});

const roleLabel = computed(() => {
  const role = page.props.auth?.user?.role;
  const map = { ADMIN: 'Admin Kurikulum', TEACHER: 'Guru', STUDENT: 'Siswa' };
  return map[role] || 'Pengguna';
});

const userInitial = computed(() => {
  const name = page.props.auth?.user?.name || 'U';
  return name.split(' ').map(w => w[0]).slice(0, 2).join('').toUpperCase();
});


const showDevTimeModal = ref(false);
const pickerDate = ref('');
const pickerHour = ref('00');
const pickerMinute = ref('00');
const localDateTimeString = ref('');
const devTimeForm = useForm({
  target_time: '',
});

const minDateTimeString = computed(() => {
  const realTimeStr = page.props.app?.real_time;
  if (!realTimeStr) return '';
  return realTimeStr.replace(' ', 'T').slice(0, 16);
});

const openDevTimeModal = () => {
  const d = new Date(serverTime.value.getTime() - serverTime.value.getTimezoneOffset() * 60000);
  const isoStr = d.toISOString();
  pickerDate.value = isoStr.slice(0, 10);
  pickerHour.value = isoStr.slice(11, 13);
  pickerMinute.value = isoStr.slice(14, 16);
  localDateTimeString.value = isoStr.slice(0, 16);
  showDevTimeModal.value = true;
};

const setQuickTime = (type) => {
  const d = new Date(serverTime.value);
  const realTime = page.props.app?.real_time ? new Date(page.props.app.real_time.replace(' ', 'T')) : new Date();
  
  if (type === 'kbm-pagi') {
    d.setHours(7, 30, 0);
    if (d < realTime) {
      d.setDate(d.getDate() + 1);
    }
  } else if (type === 'kbm-siang') {
    d.setHours(13, 0, 0);
    if (d < realTime) {
      d.setDate(d.getDate() + 1);
    }
  } else if (type === 'besok') {
    d.setDate(d.getDate() + 1);
    d.setHours(8, 0, 0);
  }
  const tzOffset = d.getTimezoneOffset() * 60000;
  const isoStr = new Date(d.getTime() - tzOffset).toISOString();
  pickerDate.value = isoStr.slice(0, 10);
  pickerHour.value = isoStr.slice(11, 13);
  pickerMinute.value = isoStr.slice(14, 16);
  localDateTimeString.value = isoStr.slice(0, 16);
};

const submitDevTime = () => {
  const formatted = `${pickerDate.value} ${pickerHour.value}:${pickerMinute.value}:00`;
  devTimeForm.target_time = formatted;
  devTimeForm.post('/dev/time/update', {
    onSuccess: () => {
      showDevTimeModal.value = false;
    }
  });
};

const clearGroupOptions = [
  { key: 'ABSENSI_KBM', label: 'Absensi & Sesi KBM (absen siswa/guru, sesi, link pantau, anomali)' },
  { key: 'TUGAS_NILAI', label: 'Pengumpulan Tugas & Nilai (submission, skor, rapor)' },
  { key: 'UJIAN_LIVE', label: 'Ujian Live & Kuesioner (jawaban siswa)' },
  { key: 'LOG_PERMINTAAN', label: 'Log Sinkron & Permintaan Reset Password' },
];
const clearForm = useForm({ groups: ['ABSENSI_KBM'], confirm: '' });
const submitClearRunningData = () => {
  clearForm.post('/dev/clear-running-data', {
    preserveScroll: true,
    onSuccess: () => {
      clearForm.confirm = '';
      showDevTimeModal.value = false;
    },
  });
};

const resetDevTime = () => {
  router.post('/dev/time/reset', {}, {
    onSuccess: () => {
      showDevTimeModal.value = false;
    }
  });
};


// Global Toast System Logic
const toastMessage = ref('');
const toastType = ref('success');
let toastTimeout = null;

const showToast = (msg, type = 'success') => {
  toastMessage.value = msg;
  toastType.value = type;
  if (toastTimeout) clearTimeout(toastTimeout);
  toastTimeout = setTimeout(() => {
    toastMessage.value = '';
  }, 4000);
};

const notifyLockedSidebar = () => {
  showToast('Navigasi dikunci selama Sesi KBM aktif. Simpan atau akhiri sesi terlebih dahulu.', 'warning');
};

// Listeners for global notifications
let unregisterSuccess = null;
let unregisterError = null;

const handleCustomToast = (event) => {
  const { message, type } = event.detail || {};
  if (message) {
    showToast(message, type || 'success');
  }
};

onMounted(() => {
  // Listen to programmatically triggered toasts
  window.addEventListener('toast', handleCustomToast);

  // Listen to Inertia request success
  unregisterSuccess = router.on('success', (event) => {
    const flash = event.detail.page.props.flash;
    if (flash?.success) {
      showToast(flash.success, 'success');
    } else if (flash?.message) {
      showToast(flash.message, 'success');
    }
  });

  // Listen to Inertia request error
  unregisterError = router.on('error', (event) => {
    const flash = event.detail.page.props.flash;
    if (flash?.error) {
      showToast(flash.error, 'error');
    } else {
      // Find the first validation error if any
      const errors = event.detail.page.props.errors || {};
      const firstError = Object.values(errors)[0];
      if (firstError) {
        showToast(firstError, 'error');
      }
    }
  });

  // Check initial flash message on mount
  const initialFlash = page.props.flash;
  if (initialFlash?.success) {
    showToast(initialFlash.success, 'success');
  } else if (initialFlash?.message) {
    showToast(initialFlash.message, 'success');
  } else if (initialFlash?.error) {
    showToast(initialFlash.error, 'error');
  }
});

onUnmounted(() => {
  window.removeEventListener('toast', handleCustomToast);
  if (unregisterSuccess) unregisterSuccess();
  if (unregisterError) unregisterError();
  if (toastTimeout) clearTimeout(toastTimeout);
});
</script>

<script setup lang="ts">
// Root shell SPA. Layout per modul (sidebar/header) ada di shared/layouts (RedesignShell).
// CR-196 (K4): wadah toast global dipasang SEKALI di sini; halaman memanggil useToast().
import { UiToastViewport } from '@/shared/ui'
</script>

<template>
  <div class="min-h-screen bg-slate-50 text-slate-800">
    <RouterView />
    <UiToastViewport />
  </div>
</template>

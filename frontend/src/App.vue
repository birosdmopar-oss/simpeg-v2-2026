<script setup lang="ts">
// Root shell SPA. Layout per modul (sidebar/header) ada di shared/layouts (RedesignShell).
// CR-196 (K4): wadah toast global dipasang SEKALI di sini; halaman memanggil useToast().
// CR-206: garis progres perpindahan halaman global (muncul bila perpindahan > 150 ms).
import { useNavigasiMuat } from '@/shared/composables/useNavigasiMuat'
import { UiNavProgress, UiToastViewport } from '@/shared/ui'

const pindahHalaman = useNavigasiMuat()
</script>

<template>
  <div class="min-h-screen bg-slate-50 text-slate-800">
    <UiNavProgress :aktif="pindahHalaman" />
    <RouterView />
    <UiToastViewport />
  </div>
</template>

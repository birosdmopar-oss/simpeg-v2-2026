<script setup lang="ts">
// Pembungkus route /disiplin/*: layar Disiplin dirender di dalam RedesignShell (navbar sticky, menu samping, breadcrumb
// bawaan "Beranda / <meta.title>"), sama seperti halaman modul lain (AGENTS.md §3.5, CR-260).
import RedesignShell from '@/shared/layouts/RedesignShell.vue'
</script>

<template>
  <RedesignShell>
    <RouterView />
  </RedesignShell>
</template>

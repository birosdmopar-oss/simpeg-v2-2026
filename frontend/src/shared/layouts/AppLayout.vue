<script setup lang="ts">
/**
 * CR-310 — layout rute induk: kerangka aplikasi dipasang sekali, halaman dirender lewat `<RouterView>` di dalamnya.
 * Semua rute berlogin menjadi anak rute ini (`router/index.ts`); rute publik (login, lupa/reset password, verifikasi,
 * halaman cetak) tetap di luar, tanpa kerangka.
 */
import ShellKerangka from './ShellKerangka.vue'
</script>

<template>
  <ShellKerangka><RouterView /></ShellKerangka>
</template>

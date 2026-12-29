<script setup lang="ts">
/**
 * Kartu "Kontak Helpdesk" layar pemilik (B2, E-07): `GET kontak/aktif` (role 1–7, array tanpa status/stempel). Teks polos.
 * CR-368: kartu kaca V5 (Figma `3227:278342`).
 */
import { onMounted, ref } from 'vue'

import { isApiError } from '@/lib/axios'
import { UiCard, UiContentSkeleton } from '@/shared/ui'

import { kontakHaloService } from '../services/master.service'
import type { KontakAktif } from '../types'

const kontak = ref<KontakAktif[]>([])
const memuat = ref(true)
const galat = ref('')

onMounted(async () => {
  try {
    kontak.value = await kontakHaloService.aktif()
  } catch (e) {
    galat.value = isApiError(e) ? e.message : 'Kontak helpdesk tidak dapat dimuat.'
  } finally {
    memuat.value = false
  }
})
</script>

<template>
  <UiCard glass title="Kontak Helpdesk" data-testid="halo-kontak">
    <UiContentSkeleton v-if="memuat" varian="baris" />
    <p v-else-if="galat" class="text-[0.8125rem] leading-5 text-danger" role="alert">{{ galat }}</p>
    <p v-else-if="kontak.length === 0" class="text-[0.8125rem] leading-5 text-v5-text-muted">Belum ada kontak helpdesk.</p>
    <ul v-else class="space-y-3 text-[0.8125rem] leading-5 text-v5-text">
      <li v-for="k in kontak" :key="k.id" :data-testid="`halo-kontak-${k.id}`">
        <p>{{ k.nama }}</p>
        <p>{{ k.kontak }}</p>
        <p v-if="k.email">{{ k.email }}</p>
      </li>
    </ul>
  </UiCard>
</template>

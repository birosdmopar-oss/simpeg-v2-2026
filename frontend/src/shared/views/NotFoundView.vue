<script setup lang="ts">
/** CR-376 (K-12, putusan Horii 25-12): alamat yang tidak ada memberi pesan, bukan dialihkan diam-diam ke Beranda. */
import { Home } from 'lucide-vue-next'

import RedesignShell from '@/shared/layouts/RedesignShell.vue'
import { UiButton, UiCard, UiStateMessage } from '@/shared/ui'
</script>

<template>
  <RedesignShell :breadcrumbs="[{ label: 'Beranda', to: { name: 'home' } }, { label: 'Halaman tidak ditemukan' }]">
    <UiCard glass data-testid="not-found-page">
      <UiStateMessage type="no-result" code="404" title="Halaman tidak ditemukan" title-tag="h1" description="Alamat yang Anda buka salah atau halamannya sudah dipindahkan.">
        <template #actions>
          <UiButton :to="{ name: 'home' }" data-testid="not-found-home"><Home class="h-4 w-4" aria-hidden="true" /> Kembali ke Beranda</UiButton>
        </template>
      </UiStateMessage>
    </UiCard>
  </RedesignShell>
</template>

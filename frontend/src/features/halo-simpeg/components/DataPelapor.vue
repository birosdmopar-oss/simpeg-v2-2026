<script setup lang="ts">
/**
 * CR-368 (Figma `3227:278342`): tombol "Data pelapor" di kepala percakapan petugas; klik / Enter / Spasi membuka panel berisi
 * nama, NIP, jabatan, dan unit kerja pelapor (`snapshot` dari BE, hanya untuk petugas tiket). Menggantikan ikon + tooltip lama
 * dan berlaku sama di semua lebar layar. Email dan No HP pada Figma belum dikirim BE, jadi tidak ditampilkan.
 */
import { X } from 'lucide-vue-next'
import { PopoverClose, PopoverContent, PopoverPortal, PopoverRoot, PopoverTrigger } from 'radix-vue'
import { computed, useId } from 'vue'

import { UiButton } from '@/shared/ui'

import type { SnapshotPelapor } from '../types'

const props = defineProps<{ nama: string; snapshot: SnapshotPelapor }>()
const idJudul = `${useId()}-pelapor`
const baris = computed(() => [
  { label: 'Nama', isi: props.nama },
  { label: 'NIP', isi: props.snapshot.nip },
  { label: 'Jabatan', isi: props.snapshot.jabatan ?? '—' },
  { label: 'Unit kerja', isi: props.snapshot.satker ?? '—' },
])
</script>

<template>
  <PopoverRoot>
    <PopoverTrigger as-child>
      <UiButton size="sm" variant="secondary" data-testid="halo-thread-snapshot">Data pelapor</UiButton>
    </PopoverTrigger>
    <PopoverPortal>
      <PopoverContent
        align="end"
        :side-offset="8"
        :collision-padding="16"
        class="z-50 w-[min(18rem,calc(100vw-2rem))] rounded-v5-lg border border-white/75 bg-white p-4 shadow-v5-glass-thick focus:outline-none"
        :aria-labelledby="idJudul"
        data-testid="halo-data-pelapor"
      >
        <div class="flex items-center justify-between gap-3">
          <p :id="idJudul" class="text-[0.9375rem] font-semibold leading-6 text-v5-text">Data pelapor</p>
          <PopoverClose
            class="-mr-1 grid h-8 w-8 place-items-center rounded-full text-v5-text-muted transition hover:bg-slate-100 hover:text-v5-text focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-tertiary"
            aria-label="Tutup data pelapor"
          >
            <X class="h-4 w-4" aria-hidden="true" />
          </PopoverClose>
        </div>
        <dl class="mt-2 space-y-2">
          <div v-for="b in baris" :key="b.label">
            <dt class="text-[0.75rem] leading-4 text-v5-text-muted">{{ b.label }}</dt>
            <dd class="break-words text-[0.8125rem] leading-5 text-v5-text">{{ b.isi }}</dd>
          </div>
        </dl>
      </PopoverContent>
    </PopoverPortal>
  </PopoverRoot>
</template>

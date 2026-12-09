<script setup lang="ts">
/**
 * Daftar deskripsi V5 (CR-241): pasangan label/nilai semantik `dl/dt/dd` untuk kartu "Informasi Pengajuan" dan sejenisnya.
 * Satu kolom di layar kecil, dua kolom mulai `md` (pola `CutiDetailPage`). Nilai kosong (`null`/`''`) tampil "—". Nilai
 * khusus (badge, tautan) lewat slot `nilai-<key>`. Komponen non-interaktif: tanpa fokus/keyboard sendiri.
 */
export interface DescriptionItem {
  key: string
  label: string
  value?: string | number | null
  /** Baris selebar dua kolom (teks panjang). */
  penuh?: boolean
}

withDefaults(defineProps<{ items: DescriptionItem[]; testid?: string }>(), { testid: 'ui-description-list' })

const kosong = (v: DescriptionItem['value']): boolean => v === null || v === undefined || v === ''
</script>

<template>
  <dl class="grid gap-x-8 gap-y-4 md:grid-cols-2" data-ui="description-list" :data-testid="testid">
    <div v-for="item in items" :key="item.key" :class="item.penuh ? 'md:col-span-2' : ''" :data-testid="`${testid}-${item.key}`">
      <dt class="text-[0.75rem] leading-4 text-v5-text-muted">{{ item.label }}</dt>
      <dd class="mt-0.5 break-words text-[0.875rem] leading-5 text-v5-text">
        <slot :name="`nilai-${item.key}`" :item="item">{{ kosong(item.value) ? '—' : item.value }}</slot>
      </dd>
    </div>
  </dl>
</template>

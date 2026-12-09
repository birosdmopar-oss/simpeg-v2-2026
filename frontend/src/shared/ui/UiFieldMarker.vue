<script setup lang="ts">
/**
 * Penanda per isian (CR-239, P1-b; Figma Flow 02 frame 2435:26069 / 2435:25290): pil kecil bertitik bernada peringatan
 * di bawah isian form, dengan keterangan kecil opsional di sampingnya. Hanya keadaan Pending (P-1): Figma "Approved"
 * tidak dipakai karena tidak ada sumber datanya. Teks SELALU dari pemanggil (prop) — komponen tidak punya teks bawaan.
 *
 * Aksesibilitas: bukan elemen interaktif (tidak masuk urutan Tab); `role="note"` dengan nama aksesibel = teks penanda
 * (+ keterangan), dibaca pembaca layar sesudah isiannya dalam urutan baca. Pemanggil boleh memberi `id` supaya isian dapat
 * merujuknya lewat `aria-describedby`.
 */
import UiBadge from './UiBadge.vue'

withDefaults(
  defineProps<{
    /** Teks pil, mis. "Sedang ditinjau admin". */
    teks: string
    /** Keterangan kecil opsional di samping pil. */
    keterangan?: string
    id?: string
    testid?: string
  }>(),
  { keterangan: '', id: undefined, testid: 'ui-field-marker' },
)
</script>

<template>
  <div
    :id="id"
    role="note"
    :aria-label="keterangan ? `${teks}. ${keterangan}` : teks"
    class="mt-1.5 flex flex-wrap items-center gap-x-2 gap-y-1"
    data-ui="field-marker"
    :data-testid="testid"
  >
    <UiBadge tone="warning" dot size="sm" wrap>{{ teks }}</UiBadge>
    <span v-if="keterangan" class="text-[0.75rem] leading-4 text-v5-text-muted">{{ keterangan }}</span>
  </div>
</template>

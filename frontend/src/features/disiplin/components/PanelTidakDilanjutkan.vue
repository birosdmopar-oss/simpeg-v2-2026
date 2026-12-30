<script setup lang="ts">
/**
 * Kasus tidak dilanjutkan (prototipe v28): hasil, kode alasan, nomor arsip, dan form buka kembali (FD-20, AC-D03.8) —
 * alasan wajib (bukti atau informasi baru, ≤ 500); eksekusi lewat ConfirmDialog di induk.
 */
import { computed, ref } from 'vue'

import { UiButton, UiTextarea } from '@/shared/ui'

import { OPSI_HASIL } from '../constants'
import type { Kasus, ReferensiDisiplin, Verifikasi } from '../types'

const props = defineProps<{ kasus: Kasus; verifikasi: Verifikasi | null; referensi: ReferensiDisiplin | null; bolehBuka: boolean; galat?: string }>()

const emit = defineEmits<{ bukaKembali: [alasan: string] }>()

const alasan = ref('')
const galatLokal = ref('')

const hasil = computed(() => OPSI_HASIL.find((o) => o.value === props.verifikasi?.hasil)?.label ?? null)
const kode = computed(() => {
  const k = props.verifikasi?.kode_alasan
  if (!k) return null
  const r = props.referensi?.kode_alasan.find((x) => x.kode === k)
  return r ? `${k} — ${r.alasan}` : k
})

function ajukan(): void {
  galatLokal.value = alasan.value.trim() === '' ? 'Alasan membuka kembali wajib diisi.' : ''
  if (galatLokal.value === '') emit('bukaKembali', alasan.value.trim())
}
</script>

<template>
  <div class="flex flex-col gap-4" data-testid="disiplin-tidak-lanjut">
    <dl class="grid gap-3 text-sm sm:grid-cols-3">
      <div>
        <dt class="text-xs text-slate-500">Hasil verifikasi</dt>
        <dd class="text-slate-900">{{ hasil ?? '—' }}</dd>
      </div>
      <div>
        <dt class="text-xs text-slate-500">Kode alasan</dt>
        <dd class="text-slate-900">{{ kode ?? '—' }}</dd>
      </div>
      <div>
        <dt class="text-xs text-slate-500">Nomor arsip</dt>
        <dd class="font-medium text-slate-900" data-testid="disiplin-nomor-arsip">{{ kasus.nomor_arsip ?? '—' }}</dd>
      </div>
      <div v-if="verifikasi?.tujuan_pengalihan">
        <dt class="text-xs text-slate-500">Dialihkan ke</dt>
        <dd class="text-slate-900">{{ verifikasi.tujuan_pengalihan }}</dd>
      </div>
    </dl>

    <form v-if="bolehBuka" class="flex flex-col gap-3 border-t border-slate-100 pt-4" novalidate @submit.prevent="ajukan">
      <UiTextarea
        v-model="alasan"
        label="Alasan membuka kembali (bukti atau informasi baru)"
        :max-chars="500"
        :rows="3"
        required
        :error="galatLokal || galat"
        testid="disiplin-buka-alasan"
      />
      <div>
        <UiButton type="submit" variant="warning" data-testid="disiplin-buka-kembali">Buka kembali</UiButton>
      </div>
    </form>
  </div>
</template>

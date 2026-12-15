<script setup lang="ts">
/**
 * Tab Pihak: terlapor (snapshot registrasi), pelapor, dan tautan kasus. Identitas pelapor TIDAK ada di detail (K-10 = A):
 * dibuka eksplisit lewat "Lihat identitas pelapor" → `GET kasus/{id}/pelapor` (setiap pembukaan dicatat audit).
 */
import { computed, ref } from 'vue'

import { UiButton, UiNotice } from '@/shared/ui'

import { LABEL_PELAPOR } from '../constants'
import { disiplinService, pesanGalat } from '../services/disiplin.service'
import type { Kasus, Pelapor } from '../types'

const props = defineProps<{ kasus: Kasus; bolehLihatPelapor: boolean }>()

const pelapor = ref<Pelapor | null>(null)
const memuat = ref(false)
const galat = ref('')

async function lihatPelapor(): Promise<void> {
  memuat.value = true
  galat.value = ''
  try {
    pelapor.value = await disiplinService.pelapor(props.kasus.id)
  } catch (err) {
    galat.value = pesanGalat(err, 'Identitas pelapor gagal dimuat.')
  } finally {
    memuat.value = false
  }
}

const terlapor = computed<[string, string | null][]>(() => {
  const t = props.kasus.terlapor
  return [
  ['Nama', t.nama],
  ['NIP', t.nip],
  ['Jenis ASN', t.jenis_asn],
  ['Pangkat/golongan', t.pangkat_gol],
  ['Jabatan', t.jabatan],
  ['Unit', t.unit],
  ['Satuan kerja', t.satker],
  ['Penempatan', t.penempatan],
    ['Atasan langsung', t.nama_atasan],
  ]
})
</script>

<template>
  <div class="grid gap-6 lg:grid-cols-2" data-testid="disiplin-tab-pihak">
    <section>
      <h3 class="mb-2 text-sm font-semibold text-slate-900">Terlapor</h3>
      <dl class="grid gap-2 text-sm">
        <div v-for="[label, nilai] in terlapor" :key="label" class="grid grid-cols-[10rem_1fr] gap-2">
          <dt class="text-slate-500">{{ label }}</dt>
          <dd class="text-slate-900">{{ nilai || '—' }}</dd>
        </div>
      </dl>
    </section>

    <section v-if="kasus.pelapor_jenis">
      <h3 class="mb-2 text-sm font-semibold text-slate-900">Pelapor</h3>
      <p class="text-sm text-slate-700">{{ LABEL_PELAPOR[kasus.pelapor_jenis] }}</p>
      <template v-if="kasus.pelapor_jenis !== 'anonim' && bolehLihatPelapor">
        <dl v-if="pelapor" class="mt-2 grid gap-2 text-sm" data-testid="disiplin-pelapor">
          <div v-if="pelapor.nip" class="grid grid-cols-[10rem_1fr] gap-2"><dt class="text-slate-500">NIP</dt><dd>{{ pelapor.nip }}</dd></div>
          <div class="grid grid-cols-[10rem_1fr] gap-2"><dt class="text-slate-500">Nama</dt><dd>{{ pelapor.nama || '—' }}</dd></div>
          <div class="grid grid-cols-[10rem_1fr] gap-2"><dt class="text-slate-500">Kontak</dt><dd>{{ pelapor.kontak || '—' }}</dd></div>
        </dl>
        <div v-else class="mt-2">
          <UiButton variant="secondary" appearance="outline" size="sm" :loading="memuat" data-testid="disiplin-lihat-pelapor" @click="lihatPelapor">
            Lihat identitas pelapor
          </UiButton>
          <p class="mt-1 text-xs text-slate-500">Identitas pelapor dirahasiakan; setiap pembukaan dicatat dalam jejak audit.</p>
        </div>
        <UiNotice v-if="galat" tone="danger" class="mt-2">{{ galat }}</UiNotice>
      </template>

      <template v-if="kasus.kasus_induk || (kasus.kasus_tergabung && kasus.kasus_tergabung.length > 0)">
        <h3 class="mb-2 mt-6 text-sm font-semibold text-slate-900">Kasus terkait</h3>
        <ul class="space-y-1 text-sm">
          <li v-if="kasus.kasus_induk">
            Digabung ke
            <RouterLink class="font-medium text-brand-primary underline" :to="{ name: 'disiplin-kasus-detail', params: { id: kasus.kasus_induk.id } }">
              {{ kasus.kasus_induk.nomor }}
            </RouterLink>
          </li>
          <li v-for="k in kasus.kasus_tergabung ?? []" :key="k.id">
            Tergabung:
            <RouterLink class="font-medium text-brand-primary underline" :to="{ name: 'disiplin-kasus-detail', params: { id: k.id } }">{{ k.nomor }}</RouterLink>
          </li>
        </ul>
      </template>
    </section>
  </div>
</template>

<script setup lang="ts">
/**
 * Validasi Promosi/Mutasi (PRD §6.2, §7.10; prototipe v31 `vValidasi()`; SK E.2; P; tanpa frame Figma, PN-D7). Pilih pegawai
 * (pola pencarian Registrasi) + jenis usulan → `GET validasi` (server menghitung): status hukuman (blokir promosi aktif →
 * tidak dapat diproses untuk promosi/mutasi; untuk penugasan berisiko → peringatan, dapat diproses dengan catatan PIC, MAKE-510
 * 7b), Pembelajaran Integritas "Data belum tersedia" (K-13 = C), persyaratan lain. "Catat hasil validasi" → ConfirmDialog →
 * `POST validasi`. Penugasan berisiko belum dapat dicatat sampai DBV-510 digabung: tombol nonaktif + tooltip [I].
 */
import { ClipboardCheck } from 'lucide-vue-next'
import { computed, ref, watch } from 'vue'

import ConfirmDialog from '@/shared/components/ConfirmDialog.vue'
import { UiBadge, UiButton, UiCard, UiContentSkeleton, UiNotice, UiSelect, UiTooltip } from '@/shared/ui'

import PilihPegawaiDisiplin from '../components/PilihPegawaiDisiplin.vue'
import { ALASAN_CATAT_PENUGASAN_BERISIKO, DESKRIPSI_VALIDASI, LABEL_HASIL_VALIDASI, LABEL_STATUS_BUTIR, OPSI_JENIS_USULAN } from '../constants'
import { formatTanggal } from '../kasus'
import { disiplinService, pesanGalat } from '../services/disiplin.service'
import type { JenisUsulanValidasi, PegawaiRingkas, Validasi } from '../types'

const pegawai = ref<PegawaiRingkas | null>(null)
const jenis = ref<JenisUsulanValidasi>('promosi')
const hasil = ref<Validasi | null>(null)
const memuat = ref(false)
const galat = ref('')
const pesan = ref('')
const konfirmasi = ref(false)
const mencatat = ref(false)
let urutan = 0

/** Sampai DBV-510 digabung, `POST validasi` menolak `penugasan_berisiko` (422) — kontrak MAKE-510 "Kebutuhan skema". */
const bisaCatat = computed(() => jenis.value !== 'penugasan_berisiko')

async function cek(): Promise<void> {
  const ke = ++urutan
  hasil.value = null
  galat.value = ''
  pesan.value = ''
  if (!pegawai.value) return
  memuat.value = true
  try {
    const r = await disiplinService.validasi(pegawai.value.nip, jenis.value)
    if (ke === urutan) hasil.value = r
  } catch (err) {
    if (ke === urutan) galat.value = pesanGalat(err, 'Validasi gagal dimuat.')
  } finally {
    if (ke === urutan) memuat.value = false
  }
}

watch([pegawai, jenis], () => void cek())

function pilihJenis(v: string | number | null): void {
  const nilai = String(v) as JenisUsulanValidasi
  if (OPSI_JENIS_USULAN.some((o) => o.value === nilai)) jenis.value = nilai
}

async function catat(): Promise<void> {
  if (!pegawai.value) return
  mencatat.value = true
  galat.value = ''
  try {
    const r = await disiplinService.catatValidasi(pegawai.value.nip, jenis.value)
    hasil.value = r.validasi
    pesan.value = `Hasil validasi dicatat (${r.hasil === 'memenuhi' ? 'memenuhi' : 'tidak memenuhi'}).`
  } catch (err) {
    galat.value = pesanGalat(err, 'Hasil validasi gagal dicatat.')
  } finally {
    mencatat.value = false
    konfirmasi.value = false
  }
}

const labelJenis = computed(() => OPSI_JENIS_USULAN.find((o) => o.value === jenis.value)?.label.toLowerCase() ?? '')
const hasilTampil = computed(() => (hasil.value ? (LABEL_HASIL_VALIDASI[hasil.value.hasil] ?? { label: hasil.value.hasil, tone: 'warning' as const }) : null))
const statusButir = (s: string) => LABEL_STATUS_BUTIR[s] ?? { label: s, tone: 'neutral' as const }
</script>

<template>
  <section class="flex flex-col gap-4" data-testid="disiplin-validasi">
    <div class="max-w-3xl">
      <h1 class="text-xl font-semibold text-slate-900">Validasi Promosi/Mutasi</h1>
      <p class="text-sm text-v5-text-secondary">{{ DESKRIPSI_VALIDASI }}</p>
    </div>

    <UiCard>
      <div class="grid gap-4 lg:grid-cols-[minmax(0,1fr)_16rem]">
        <PilihPegawaiDisiplin v-model:pegawai="pegawai" label="Pegawai yang diusulkan" untuk="terlapor" testid="disiplin-validasi-pegawai" />
        <UiSelect :model-value="jenis" :options="OPSI_JENIS_USULAN" label="Jenis usulan" data-testid="disiplin-validasi-jenis" @update:model-value="pilihJenis" />
      </div>
    </UiCard>

    <UiNotice v-if="galat" tone="danger" data-testid="disiplin-validasi-galat">{{ galat }}</UiNotice>
    <UiNotice v-if="pesan" tone="success" data-testid="disiplin-validasi-pesan">{{ pesan }}</UiNotice>
    <UiContentSkeleton v-if="memuat" />

    <UiCard v-if="hasil && hasilTampil" data-testid="disiplin-validasi-hasil">
      <div class="flex flex-wrap items-center justify-between gap-2">
        <h2 class="text-base font-semibold text-slate-900">Hasil validasi</h2>
        <UiBadge :tone="hasilTampil.tone" data-testid="disiplin-validasi-hasil-badge">{{ hasilTampil.label }}</UiBadge>
      </div>
      <div class="scrollbar-slim mt-3 overflow-x-auto">
        <table class="min-w-full text-sm">
          <caption class="sr-only">Butir validasi usulan {{ labelJenis }} {{ hasil.pegawai.nama }}</caption>
          <thead class="bg-slate-50">
            <tr>
              <th scope="col" class="px-4 py-2 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">Butir</th>
              <th scope="col" class="px-4 py-2 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">Status</th>
              <th scope="col" class="px-4 py-2 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">Dasar</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100">
            <tr v-for="b in hasil.butir" :key="b.kode" :data-testid="`disiplin-validasi-butir-${b.kode}`">
              <th scope="row" class="px-4 py-3 text-left font-semibold text-slate-900">{{ b.label }}</th>
              <td class="px-4 py-3">
                <UiBadge :tone="statusButir(b.status).tone" wrap>{{ statusButir(b.status).label }}</UiBadge>
                <ul v-if="b.rincian.length" class="mt-1 text-xs text-slate-600">
                  <li v-for="(r, i) in b.rincian" :key="i">{{ [r.hukuman, r.nomor_kasus, r.akhir ? `s.d. ${formatTanggal(r.akhir)}` : null].filter(Boolean).join(' · ') }}</li>
                </ul>
              </td>
              <td class="whitespace-nowrap px-4 py-3 text-xs text-slate-500">{{ b.dasar }}</td>
            </tr>
          </tbody>
        </table>
      </div>

      <div class="mt-3 flex flex-col gap-3">
        <UiNotice v-for="(p, i) in hasil.peringatan" :key="i" tone="warning" data-testid="disiplin-validasi-peringatan">{{ p }}</UiNotice>
        <UiNotice v-if="hasil.pemberitahuan" tone="warning" data-testid="disiplin-validasi-pemberitahuan">
          <b>Pemberitahuan kepada pegawai (SK E.2.f):</b> {{ hasil.pemberitahuan }}
        </UiNotice>
        <p v-if="hasil.catatan" class="text-xs text-slate-500" data-testid="disiplin-validasi-catatan">{{ hasil.catatan }}</p>
        <div>
          <UiButton v-if="bisaCatat" :loading="mencatat" data-testid="disiplin-validasi-catat" @click="konfirmasi = true">
            <ClipboardCheck class="size-4" aria-hidden="true" /> Catat hasil validasi
          </UiButton>
          <UiTooltip v-else :content="ALASAN_CATAT_PENUGASAN_BERISIKO">
            <button
              type="button"
              aria-disabled="true"
              class="inline-flex cursor-not-allowed items-center gap-2 rounded-lg bg-v5-disabled px-4 py-2 text-sm font-medium text-v5-text-disabled focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2"
              data-testid="disiplin-validasi-catat"
              @click.prevent
            >
              <ClipboardCheck class="size-4" aria-hidden="true" /> Catat hasil validasi
            </button>
          </UiTooltip>
        </div>
      </div>
    </UiCard>

    <ConfirmDialog
      v-model:open="konfirmasi"
      title="Catat hasil validasi?"
      description="Hasil validasi akan dicatat."
      :loading="mencatat"
      keep-open
      @confirm="catat"
    />
  </section>
</template>

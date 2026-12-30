<script setup lang="ts">
/**
 * Pengaturan › Parameter tenggat (PRD §7.10; prototipe v31 `vPengaturan` tab "Parameter tenggat"; A). `GET pengaturan/parameter`;
 * isian angka per baris + simpan per baris lewat ConfirmDialog (`PUT pengaturan/parameter/{kode}`; 422 `errors.nilai` tampil di
 * baris). AC-D10.2: parameter `kebijakan_internal` (P05, P08) berlabel "Kebijakan internal". Satu aksi per baris → tombol ikon
 * "Simpan" (AGENTS.md §1), nonaktif + tooltip selama nilai belum diubah.
 */
import { Save } from 'lucide-vue-next'
import { onMounted, reactive, ref } from 'vue'

import ConfirmDialog from '@/shared/components/ConfirmDialog.vue'
import { UiBadge, UiCard, UiIconButton, UiNotice, UiTableSkeleton, UiTextField, useToast } from '@/shared/ui'

import { CATATAN_PARAMETER } from '../../constants'
import { disiplinService, galatKolom, pesanGalat } from '../../services/disiplin.service'
import type { ParameterDisiplin } from '../../types'

const TH = 'px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-500'
const SATUAN: Record<string, string> = { hari_kerja: 'hari kerja', tanggal: 'tanggal dalam bulan' }

const toast = useToast()
const daftar = ref<ParameterDisiplin[]>([])
const nilai = reactive<Record<string, string>>({})
const galat = reactive<Record<string, string>>({})
const memuat = ref(true)
const galatMuat = ref('')
const dipilih = ref<ParameterDisiplin | null>(null)
const menyimpan = ref(false)

async function muat(): Promise<void> {
  memuat.value = true
  galatMuat.value = ''
  try {
    daftar.value = await disiplinService.parameter()
    for (const p of daftar.value) nilai[p.kode] = String(p.nilai)
  } catch (err) {
    galatMuat.value = pesanGalat(err, 'Parameter gagal dimuat.')
  } finally {
    memuat.value = false
  }
}

const berubah = (p: ParameterDisiplin): boolean => (nilai[p.kode] ?? '').trim() !== String(p.nilai)

function minta(p: ParameterDisiplin): void {
  galat[p.kode] = ''
  if (!/^\d+$/.test((nilai[p.kode] ?? '').trim())) {
    galat[p.kode] = 'Nilai harus bilangan bulat.'
    return
  }
  dipilih.value = p
}

async function simpan(): Promise<void> {
  const p = dipilih.value
  if (!p) return
  menyimpan.value = true
  try {
    const baru = await disiplinService.ubahParameter(p.kode, Number((nilai[p.kode] ?? '').trim()))
    daftar.value = daftar.value.map((x) => (x.kode === baru.kode ? baru : x))
    nilai[p.kode] = String(baru.nilai)
    toast.success(`Parameter ${p.kode} disimpan.`)
  } catch (err) {
    galat[p.kode] = galatKolom(err).nilai ?? pesanGalat(err, 'Parameter gagal disimpan.')
  } finally {
    menyimpan.value = false
    dipilih.value = null
  }
}

onMounted(muat)
</script>

<template>
  <div class="flex min-h-0 flex-1 flex-col gap-4" data-testid="disiplin-pengaturan-parameter">
    <UiNotice tone="warning">{{ CATATAN_PARAMETER }}</UiNotice>
    <UiNotice v-if="galatMuat" tone="danger">{{ galatMuat }}</UiNotice>
    <UiCard flush fill>
      <div class="table-fill scrollbar-slim overflow-x-auto">
        <table class="min-w-full text-sm">
          <thead class="bg-slate-50">
            <tr>
              <th scope="col" :class="TH">Kode</th>
              <th scope="col" :class="TH">Parameter</th>
              <th scope="col" :class="TH">Nilai</th>
              <th scope="col" :class="TH">Acuan</th>
              <th scope="col" :class="[TH, 'sticky right-0 z-10 bg-slate-50 text-right']">Aksi</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100">
            <tr v-if="memuat">
              <td colspan="5" class="p-0"><UiTableSkeleton :rows="7" :cols="5" label="Memuat parameter" /></td>
            </tr>
            <template v-else>
            <tr v-for="p in daftar" :key="p.kode" class="group" :data-testid="`disiplin-parameter-${p.kode}`">
              <td class="whitespace-nowrap px-4 py-3 font-mono text-slate-900">{{ p.kode }}</td>
              <td class="min-w-64 px-4 py-3 text-slate-800">{{ p.nama }}</td>
              <td class="w-44 px-4 py-3">
                <UiTextField
                  v-model="nilai[p.kode]"
                  inputmode="numeric"
                  :label="`Nilai ${p.kode}`"
                  :help-text="galat[p.kode] || SATUAN[p.satuan] || p.satuan"
                  :state="galat[p.kode] ? 'error' : 'default'"
                  class="[&_label]:sr-only"
                  :data-testid="`disiplin-parameter-nilai-${p.kode}`"
                />
              </td>
              <td class="min-w-56 px-4 py-3 text-slate-500">
                <UiBadge v-if="p.kebijakan_internal" tone="warning" size="sm" :data-testid="`disiplin-parameter-internal-${p.kode}`">Kebijakan internal</UiBadge>
                <p class="mt-1 text-xs">{{ p.acuan }}</p>
              </td>
              <td class="sticky right-0 z-10 bg-white px-4 py-3 text-right group-hover:bg-slate-50">
                <UiIconButton
                  :icon="Save"
                  :label="`Simpan ${p.kode}`"
                  :disabled="!berubah(p) || menyimpan"
                  disabled-reason="Nilai belum diubah"
                  :testid="`disiplin-parameter-simpan-${p.kode}`"
                  @click="minta(p)"
                />
              </td>
            </tr>
            </template>
          </tbody>
        </table>
      </div>
    </UiCard>

    <ConfirmDialog
      :open="dipilih !== null"
      :title="`Ubah parameter ${dipilih?.kode ?? ''}?`"
      :description="dipilih ? `${dipilih.nama} menjadi ${nilai[dipilih.kode]} ${SATUAN[dipilih.satuan] ?? dipilih.satuan}. Perubahan langsung memengaruhi tenggat dan tercatat di Jejak Audit.` : ''"
      confirm-label="Ya, simpan"
      :loading="menyimpan"
      keep-open
      @update:open="(v) => { if (!v && !menyimpan) dipilih = null }"
      @confirm="simpan"
    />
  </div>
</template>

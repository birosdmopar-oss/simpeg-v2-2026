<script setup lang="ts">
/**
 * Isian Tahap 4 · Analisis Kepegawaian dan Hukum (PRD §7.6, prototipe v28 `fieldsHtml` t=4): ringkasan hasil Tahap 3, usulan
 * tingkat hukuman (termasuk "Tidak terbukti", DBV-503/K-42; tidak mengikat Tahap 5, K-43), pejabat penetap dari matriks
 * kewenangan **aktif dan ditetapkan** saja (AC-D05.5), catatan telaah kepegawaian dan hukum (opsional).
 */
import { computed, ref, watch } from 'vue'

import { UiRadioGroup, UiSelect, UiTextarea } from '@/shared/ui'

import { DASAR_PEJABAT, OPSI_DAMPAK, OPSI_KETERKAITAN, OPSI_REKOMENDASI, OPSI_USULAN, POLA_LAINNYA } from '../constants'
import { statusKepegawaian } from '../kasus'
import type { Analisis, Kasus, Pemeriksaan, ReferensiDisiplin } from '../types'

const props = defineProps<{
  kasus: Kasus
  analisis: Analisis | null
  pemeriksaan: Pemeriksaan | null
  referensi: ReferensiDisiplin | null
  galat: Record<string, string>
  menyimpan: boolean
}>()

const emit = defineEmits<{ simpan: [patch: Record<string, unknown>] }>()

const a = computed(() => props.analisis)
const p = computed(() => props.pemeriksaan)

/** Baris matriks aktif + ditetapkan; pilihan tersimpan yang tidak lagi sah tetap tampil bertanda agar galatnya terbaca. */
const opsiPejabat = computed(() => {
  const opsi = (props.referensi?.penetap ?? []).map((m) => ({ value: String(m.id), label: m.penetap }))
  const tersimpan = a.value?.pejabat
  if (tersimpan && !opsi.some((o) => o.value === String(tersimpan.id))) {
    opsi.push({ value: String(tersimpan.id), label: `${tersimpan.penetap} (tidak aktif di matriks)` })
  }
  return opsi
})
const pemutus = computed(() => {
  const id = a.value?.pejabat?.id
  return props.referensi?.penetap?.find((m) => m.id === id)?.pemutus ?? a.value?.pejabat?.pemutus ?? null
})

const label = (opsi: { value: string; label: string }[], v: string | null | undefined) => opsi.find((o) => o.value === v)?.label ?? '—'
const ringkasan = computed(() => {
  const pola = props.referensi?.pola.find((x) => x.kode === p.value?.pola_utama)
  return [
    ['Pola utama', pola ? (pola.kode === POLA_LAINNYA ? `${pola.label}: ${p.value?.pola_lainnya_uraian ?? '—'}` : `${pola.kode} · ${pola.label}`) : '—'],
    ['Keterkaitan', label(props.referensi?.keterkaitan?.map((k) => ({ value: k.kode, label: k.label })) ?? OPSI_KETERKAITAN, p.value?.keterkaitan)],
    ['Rekomendasi', label(OPSI_REKOMENDASI, p.value?.rekomendasi)],
    ['Dampak', label(OPSI_DAMPAK, p.value?.dampak)],
    ['Ketentuan', p.value?.diktum_ketentuan || '—'],
    ['Pemeriksaan', p.value?.pelaksanaan === 'tanpa' ? 'Tanpa pemeriksaan' : p.value?.pelaksanaan === 'bap' ? 'Dengan BAP' : '—'],
    ['Status terlapor', statusKepegawaian(props.kasus.terlapor)],
  ]
})

const catKepeg = ref('')
const catHukum = ref('')
watch(
  () => [a.value?.catatan_kepegawaian, a.value?.catatan_hukum],
  () => {
    catKepeg.value = a.value?.catatan_kepegawaian ?? ''
    catHukum.value = a.value?.catatan_hukum ?? ''
  },
  { immediate: true },
)

function simpanTeks(kolom: string, nilai: string, lama: string | null | undefined): void {
  if (nilai.trim() === (lama ?? '').trim()) return
  emit('simpan', { [kolom]: nilai.trim() === '' ? null : nilai.trim() })
}

const keadaan = (kolom: string) => (props.galat[kolom] ? 'error' : 'default')
</script>

<template>
  <fieldset class="flex flex-col gap-5" :aria-busy="menyimpan || undefined" data-testid="disiplin-isian-analisis">
    <legend class="sr-only">Isian analisis kepegawaian dan hukum</legend>

    <div>
      <h3 class="mb-2 text-sm font-semibold text-slate-900">Ringkasan hasil pemeriksaan (Tahap 3)</h3>
      <dl class="grid gap-x-6 gap-y-2 rounded-lg bg-slate-50 px-4 py-3 text-sm sm:grid-cols-2" data-testid="disiplin-a-ringkasan">
        <div v-for="[k, v] in ringkasan" :key="k" :class="k === 'Ketentuan' ? 'sm:col-span-2' : ''">
          <dt class="text-slate-500">{{ k }}</dt>
          <dd class="text-slate-900">{{ v }}</dd>
        </div>
      </dl>
    </div>

    <h3 class="text-sm font-semibold text-slate-900">Analisis kepegawaian dan hukum · SK Sesmen 116/2026 Lampiran huruf E angka 3</h3>
    <div class="grid gap-5 lg:grid-cols-2">
      <UiRadioGroup
        :model-value="a?.usulan_tingkat ?? ''"
        :options="OPSI_USULAN"
        label="Usulan tingkat hukuman"
        required
        :state="keadaan('usulan_tingkat')"
        :help-text="galat.usulan_tingkat ?? 'Usulan tidak mengikat hasil keputusan Tahap 5.'"
        data-testid="disiplin-a-usulan"
        @update:model-value="emit('simpan', { usulan_tingkat: $event })"
      />
      <div class="flex flex-col gap-2">
        <UiSelect
          :model-value="a?.pejabat ? String(a.pejabat.id) : ''"
          :options="opsiPejabat"
          label="Pejabat yang berwenang menetapkan"
          placeholder="Pilih dari matriks kewenangan"
          searchable
          required
          :state="keadaan('id_matriks')"
          :help-text="galat.id_matriks ?? DASAR_PEJABAT"
          data-testid="disiplin-a-pejabat"
          @update:model-value="emit('simpan', { id_matriks: $event === '' ? null : Number($event) })"
        />
        <p v-if="pemutus" class="text-xs text-slate-500" data-testid="disiplin-a-pemutus">Pemutus keberatan: {{ pemutus }}</p>
        <p v-if="!opsiPejabat.length" class="text-xs text-amber-800">Belum ada pejabat yang ditetapkan Biro Hukum di matriks kewenangan.</p>
      </div>
    </div>

    <h3 class="text-sm font-semibold text-slate-900">Catatan hasil telaah · SK Sesmen 116/2026 Lampiran huruf E angka 3 huruf c</h3>
    <div class="grid gap-4 sm:grid-cols-2">
      <UiTextarea
        v-model="catKepeg"
        label="Telaah kepegawaian (Biro SDMO · opsional)"
        placeholder="Catatan aspek kepegawaian bila ada"
        :max-chars="2000"
        :rows="3"
        :error="galat.catatan_kepegawaian"
        testid="disiplin-a-kepeg"
        @blur="simpanTeks('catatan_kepegawaian', catKepeg, a?.catatan_kepegawaian)"
      />
      <UiTextarea
        v-model="catHukum"
        label="Telaah hukum (Biro Umum dan Hukum · opsional)"
        placeholder="Catatan dasar hukum dan kewenangan bila ada"
        :max-chars="2000"
        :rows="3"
        :error="galat.catatan_hukum"
        testid="disiplin-a-hukum"
        @blur="simpanTeks('catatan_hukum', catHukum, a?.catatan_hukum)"
      />
    </div>
  </fieldset>
</template>

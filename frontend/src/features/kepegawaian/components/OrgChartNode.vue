<script setup lang="ts">
/**
 * Satu kotak bagan struktur organisasi (B-19; hierarki templat legacy so_012025): jabatan + teks pejabat legacy
 * ("Nama, Gol, NIP"). Rekursif; garis penghubung murni CSS (`.org-tree`).
 *
 * CR-349 (Figma Flow 43, komponen Kotak Jabatan `3238:275653`): warna V5 per tingkat (Menteri merah, Es.I oranye, Es.II
 * hijau, Es.III biru muda, Es.IV indigo; garis tepi kuat + isi pucat), garis atas brand (Plt/Plh: oranye), garis aksen
 * pendek, baris tambahan (Wakil Menteri / satker), kotak lowong abu + "Lowong" miring, kotak JF garis putus-putus, lencana
 * "Plt."/"Plh." di kanan pejabat (awalan teks "Plt. "/"Plh. " diganti lencana).
 */
import { computed } from 'vue'

import { UiBadge } from '@/shared/ui'

import { pejabatTanpaAwalan } from '../soTemplat'
import type { OrgNode, SoTingkat } from '../types'

const props = defineProps<{ node: OrgNode }>()

const WARNA: Record<Exclude<SoTingkat, 'jf'>, string> = {
  menteri: 'border-v5-error-strong bg-v5-error-subtle',
  es1: 'border-v5-warning-strong bg-v5-warning-subtle',
  es2: 'border-v5-success-strong bg-v5-success-subtle',
  es3: 'border-v5-info-strong bg-v5-info-subtle',
  es4: 'border-v5-primary bg-brand-secondary',
}

const pengganti = computed(() => props.node.jenis === 'plt' || props.node.jenis === 'plh')
const lowong = computed(() => !props.node.jf && !props.node.pejabat)
const pejabat = computed(() => pejabatTanpaAwalan(props.node.pejabat, props.node.jenis))
const warna = computed(() => {
  if (props.node.jf) return 'border-dashed border-v5-border-strong bg-white/70'
  if (lowong.value) return 'border-v5-border-strong bg-v5-disabled'
  return WARNA[props.node.tingkat && props.node.tingkat !== 'jf' ? props.node.tingkat : 'es4']
})
</script>

<template>
  <li>
    <article
      class="org-card relative w-60 overflow-hidden rounded-v5-lg border text-left shadow-card"
      :class="[warna, node.jf ? 'px-3.5 py-3 text-center' : 'px-3.5 pb-3 pt-4']"
      :data-testid="`org-node-${node.id}`"
      :data-tingkat="node.tingkat"
      :aria-label="node.jf ? node.jabatan : `${node.jabatan}: ${node.pejabat || 'lowong'}`"
    >
      <span
        v-if="!node.jf"
        class="absolute inset-x-0 top-0 h-1"
        :class="pengganti && !lowong ? 'bg-v5-warning-strong' : 'bg-v5-primary'"
        aria-hidden="true"
        :data-testid="`org-node-${node.id}-garis`"
      />
      <p v-if="node.jf" class="text-[0.6875rem] italic leading-[0.9375rem] text-v5-text-secondary">{{ node.jabatan }}</p>
      <div v-else class="flex flex-col gap-1">
        <p class="text-[0.6875rem] font-semibold leading-[0.9375rem] text-v5-text">{{ node.jabatan }}</p>
        <p v-if="node.sub" class="text-[0.6875rem] leading-[0.875rem] text-v5-text-secondary">{{ node.sub }}</p>
        <span class="block h-0.5 w-8 rounded-[0.0625rem] bg-v5-primary" aria-hidden="true" />
        <p v-if="!lowong" class="flex items-start gap-1.5 text-[0.6875rem] leading-[0.9375rem] text-v5-text">
          <span class="min-w-0 flex-1 break-words">{{ pejabat }}</span>
          <UiBadge v-if="pengganti" tone="secondary" size="md" dot class="shrink-0" :data-testid="`org-node-${node.id}-jenis`">
            {{ node.jenis === 'plt' ? 'Plt.' : 'Plh.' }}
          </UiBadge>
        </p>
        <p v-else class="text-[0.6875rem] italic leading-[0.9375rem] text-v5-text-secondary" :data-testid="`org-node-${node.id}-lowong`">Lowong</p>
      </div>
    </article>

    <ul v-if="node.children.length > 0">
      <OrgChartNode v-for="child in node.children" :key="child.id" :node="child" />
    </ul>
  </li>
</template>

<style>
/* Garis penghubung pohon: setiap <li> menggambar sambungan ke induknya (kiri/kanan) dan turun ke anaknya. */
.org-tree ul {
  position: relative;
  display: flex;
  justify-content: center;
  padding-top: 1.5rem;
}
.org-tree li {
  position: relative;
  display: flex;
  flex-direction: column;
  align-items: center;
  padding: 1.5rem 0.75rem 0;
  list-style: none;
}
.org-tree li::before,
.org-tree li::after {
  content: '';
  position: absolute;
  top: 0;
  right: 50%;
  width: 50%;
  height: 1.5rem;
  border-top: 2px solid theme('colors.brand.primary.DEFAULT');
}
.org-tree li::after {
  right: auto;
  left: 50%;
  border-left: 2px solid theme('colors.brand.primary.DEFAULT');
}
.org-tree li:only-child::before,
.org-tree li:only-child::after {
  display: none;
}
.org-tree li:only-child {
  padding-top: 0;
}
.org-tree li:first-child::before,
.org-tree li:last-child::after {
  border: 0 none;
}
.org-tree li:last-child::before {
  border-right: 2px solid theme('colors.brand.primary.DEFAULT');
  border-radius: 0 0.75rem 0 0;
}
.org-tree li:first-child::after {
  border-radius: 0.75rem 0 0 0;
}
.org-tree ul ul::before {
  content: '';
  position: absolute;
  top: 0;
  left: 50%;
  height: 1.5rem;
  border-left: 2px solid theme('colors.brand.primary.DEFAULT');
}
/* Simpul akar tidak punya sambungan ke atas. */
.org-tree > li {
  padding-top: 0;
}
.org-tree > li::before,
.org-tree > li::after {
  display: none;
}
.org-tree > li > ul {
  padding-top: 1.5rem;
}
</style>

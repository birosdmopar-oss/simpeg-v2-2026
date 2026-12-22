<script setup lang="ts">
/**
 * Halaman Usulan Karpeg/Karis (B-17, WS-1 M4 MAKE-007; WS1.md §3.4.7, keputusan #5): halaman sendiri (bukan tab Detail
 * Pegawai), layout ikut legacy (`hr/rwy/karpeg`, `hr/rwy/kariskarsu`, antrean `list_ad`), style redesign. Dua tab:
 * Kartu Pegawai dan Karis/Karsu (judul pegawai menurut jenis kelamin). Isi tiap tab = mode halaman usulan mandiri
 * (UsulanMandiri): pengusul (role 2/7) melihat usulannya sendiri, role 1/4/5 melihat antrean (role 1 memproses).
 * Pilihan tab tersimpan di `?jenis=`.
 *
 * CR-233 (P3-a Kartu V5): kartu kaca berjudul (judul = remah roti yang sudah ada) membungkus tab bergaris bawah (P-25) dan
 * isi; struktur halaman tetap main (P-17: bukan tab Kelola Data).
 *
 * CR-235 (AGENTS §3.4, putusan Horii opsi B): mode antrean (role selain pengusul 2/7) = `page-fill` + kartu kaca `fill`;
 * tinggi diteruskan (flex/min-h-0) lewat tab dan kartu tabel sampai wadah `table-fill`, sehingga hanya badan tabel yang
 * menggulir. Mode pengusul (daftar pendek) tetap menggulir normal.
 */
import { computed } from 'vue'

import { useAuthStore } from '@/features/auth/stores/auth.store'
import { useRoute, useRouter } from 'vue-router'

import RedesignShell from '@/shared/layouts/RedesignShell.vue'
import { UiCard, UiTabs } from '@/shared/ui'

import { USULAN_KARISKARSU, USULAN_KARPEG, USULAN_PENGUSUL_ROLES } from '../riwayat/usulan.config'
import UsulanMandiri from '../riwayat/UsulanMandiri.vue'

const route = useRoute()
const router = useRouter()

const CONFIGS = [USULAN_KARPEG, USULAN_KARISKARSU]
const items = CONFIGS.map((c) => ({ value: c.jenis, label: c.title }))

const jenis = computed<string>({
  get: () => (CONFIGS.some((c) => c.jenis === route.query.jenis) ? String(route.query.jenis) : USULAN_KARPEG.jenis),
  set: (value) => void router.replace({ query: { ...route.query, jenis: value } }),
})
const config = computed(() => CONFIGS.find((c) => c.jenis === jenis.value) ?? USULAN_KARPEG)

const auth = useAuthStore()
const antrean = computed(() => !(auth.role !== null && USULAN_PENGUSUL_ROLES.includes(auth.role)))

const crumbs = [{ label: 'Beranda', to: { name: 'home' } }, { label: 'Usulan Karpeg/Karis' }]
</script>

<template>
  <RedesignShell :breadcrumbs="crumbs">
    <section :class="antrean ? 'page-fill flex flex-col' : ''" data-testid="usulan-karpeg-karis-section">
      <UiCard glass title="Usulan Karpeg/Karis" flush :fill="antrean" data-testid="usulan-karpeg-karis-page">
        <div class="shrink-0 border-t border-white/60 px-5">
          <UiTabs v-model="jenis" :items="items" variant="underline-v5" aria-label="Jenis usulan" />
        </div>
        <div :class="antrean ? 'flex min-h-0 flex-1 flex-col p-5' : 'p-5'">
          <UsulanMandiri :key="config.jenis" :config="config" />
        </div>
      </UiCard>
    </section>
  </RedesignShell>
</template>

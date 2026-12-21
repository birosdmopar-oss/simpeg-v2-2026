/**
 * CR-348 — Kelola Data V2 (Figma "Flow 01 V2 · Biodata collapsible" `2897:181201`, putusan Horii 21-12 §5.5):
 * - dua kolom: kartu profil vertikal (kiri) + kartu Data Umum / Data Alamat / Data Keluarga + panel "Riwayat Kepegawaian";
 * - panel bisa dibuka-tutup (`aria-expanded`), petak jenis = tablist/tab dengan roving tabindex + panah/Home/End;
 * - `?tab=<jenis>` membuka panel + jenis yang sama; menutup panel = tanpa pilihan (`?tab=data-umum`);
 * - Alamat & Keluarga tampil sebagai kartu DAN tetap ada sebagai jenis di panel;
 * - memuat = kerangka dua kolom.
 */
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('../services/pegawai.service', () => ({
  pegawaiService: { detail: vi.fn(), list: vi.fn(), updateBiodata: vi.fn(), koreksiNip: vi.fn(), foto: vi.fn(), pengajuan: vi.fn(), prosesPengajuan: vi.fn(), hapus: vi.fn(), fotoPengajuan: vi.fn(), drh: vi.fn(), dataUmum: vi.fn() },
}))
vi.mock('@/features/master-data/services/master.service', () => ({ masterService: { options: vi.fn().mockResolvedValue([]) } }))
vi.mock('../services/lampiran.service', () => ({ lampiranService: { list: vi.fn().mockResolvedValue([]), upload: vi.fn(), download: vi.fn(), remove: vi.fn() } }))
vi.mock('../services/lkh.service', () => ({
  lkhService: { list: vi.fn().mockResolvedValue({ items: [], meta: { page: 1, per_page: 20, total: 0 } }), opsi: vi.fn().mockResolvedValue(null), pdf: vi.fn(), remove: vi.fn() },
}))
vi.mock('../riwayat/riwayat.service', async (importOriginal) => {
  const actual = await importOriginal<typeof import('../riwayat/riwayat.service')>()
  return { ...actual, riwayatService: { list: vi.fn().mockResolvedValue([]), create: vi.fn(), update: vi.fn(), remove: vi.fn(), process: vi.fn() } }
})

import { Role } from '@/features/auth/types'
import { createShellRouter, loginAs } from '@/shared/layouts/__tests__/shellTestUtils'

import { pegawaiService } from '../services/pegawai.service'
import DetailPegawaiPage from '../views/DetailPegawaiPage.vue'

import { descriptor, NIP, pegawaiDetail } from './fixtures'

const detail = vi.mocked(pegawaiService.detail)

const TABS = [
  descriptor('pendidikan', 'Riwayat Pendidikan'),
  descriptor('jabatan', 'Riwayat Jabatan'),
  descriptor('alamat', 'Data Alamat'),
  descriptor('keluarga', 'Riwayat Keluarga'),
]

async function pasang(path = `/pegawai/${NIP}`) {
  loginAs(Role.SUPER_ADMIN)
  const router = createShellRouter()
  await router.push(path)
  await router.isReady()
  const wrapper = mount(DetailPegawaiPage, { global: { plugins: [router] }, attachTo: document.body })
  await flushPromises()
  return { wrapper, router }
}

const petak = (w: ReturnType<typeof mount>) => w.findAll('[data-testid="riwayat-tabs"] [role="tab"]')

afterEach(() => {
  document.body.innerHTML = ''
})
enableAutoUnmount(afterEach)

beforeEach(() => {
  detail.mockReset()
  detail.mockResolvedValue(pegawaiDetail(TABS))
})

describe('Kelola Data V2 — tata letak', () => {
  it('kolom kiri kartu profil vertikal: Arsip Data Umum → Arsip → Cetak (+ ⋯), semua berikon, testid tetap', async () => {
    const { wrapper } = await pasang()
    const profil = wrapper.get('aside[aria-label="Profil pegawai"] [data-testid="pegawai-header"]')
    expect(profil.attributes('data-vertikal')).toBe('true')
    const tombol = profil.findAll('button, a').filter((b) => ['btn-arsip', 'pegawai-header-arsip', 'btn-cetak'].includes(b.attributes('data-testid') ?? ''))
    expect(tombol.map((b) => b.attributes('data-testid'))).toEqual(['btn-arsip', 'pegawai-header-arsip', 'btn-cetak'])
    for (const b of tombol) expect(b.find('svg').exists()).toBe(true)
    expect(profil.find('[data-testid="btn-more"]').exists()).toBe(true)
  })

  it('kolom kanan: Data Umum, kartu Data Alamat, kartu Data Keluarga, lalu panel Riwayat (tertutup)', async () => {
    const { wrapper } = await pasang()
    const urutan = wrapper
      .findAll('[data-testid="kelola-data-isi"] > div > *')
      .map((e) => e.attributes('data-testid'))
    expect(urutan).toEqual(['kartu-data-umum', 'kartu-data-alamat', 'kartu-data-keluarga', 'riwayat-panel'])
    expect(wrapper.find('[data-testid="kartu-data-alamat"] [data-testid="riwayat-section-alamat"]').exists()).toBe(true)
    expect(wrapper.find('[data-testid="kartu-data-keluarga"] [data-testid="riwayat-section-keluarga"]').exists()).toBe(true)
    expect(wrapper.get('[data-testid="riwayat-panel-jumlah"]').text()).toBe('4 jenis riwayat')
  })

  it('Alamat & Keluarga tetap ada sebagai jenis di panel; memilihnya merender bagiannya di bawah panel', async () => {
    const { wrapper } = await pasang()
    expect(petak(wrapper).map((t) => t.text())).toEqual(['Riwayat Pendidikan', 'Riwayat Jabatan', 'Data Alamat', 'Riwayat Keluarga'])
    await petak(wrapper)[2].trigger('click')
    await flushPromises()
    expect(wrapper.find('[data-testid="riwayat-terpilih"] [data-testid="riwayat-section-alamat"]').exists()).toBe(true)
  })

  it('memuat → kerangka dua kolom (profil + Data Umum) di dalam bingkai', async () => {
    detail.mockReturnValue(new Promise(() => undefined))
    const { wrapper } = await pasang()
    const sibuk = wrapper.get('[data-testid="kelola-data"] [aria-busy="true"]')
    expect(sibuk.find('[data-testid="skeleton-profil"]').exists()).toBe(true)
    expect(sibuk.find('[data-ui="content-skeleton"][data-varian="detail"]').exists()).toBe(true)
  })
})

describe('Kelola Data V2 — panel Riwayat Kepegawaian', () => {
  it('kepala panel membuka/menutup (aria-expanded + aria-controls); menutup membuang pilihan dari ?tab', async () => {
    const { wrapper, router } = await pasang()
    const toggle = () => wrapper.get('[data-testid="riwayat-panel-toggle"]')
    expect(toggle().attributes('aria-expanded')).toBe('false')
    expect(toggle().attributes('aria-controls')).toBe(wrapper.get('[data-testid="riwayat-panel-isi"]').attributes('id'))
    await toggle().trigger('click')
    expect(toggle().attributes('aria-expanded')).toBe('true')

    await petak(wrapper)[0].trigger('click')
    await flushPromises()
    expect(router.currentRoute.value.query.tab).toBe('pendidikan')
    const isi = wrapper.get('[data-testid="riwayat-terpilih"]')
    expect(isi.attributes('role')).toBe('tabpanel')
    expect(isi.attributes('aria-labelledby')).toBe(petak(wrapper)[0].attributes('id'))
    expect(petak(wrapper)[0].attributes('aria-controls')).toBe(isi.attributes('id'))

    await toggle().trigger('click')
    await flushPromises()
    expect(toggle().attributes('aria-expanded')).toBe('false')
    expect(router.currentRoute.value.query.tab).toBe('data-umum')
    expect(wrapper.find('[data-testid="riwayat-terpilih"]').exists()).toBe(false)
  })

  it('?tab=<jenis> membuka panel + jenis yang sama (tautan notifikasi/arsip)', async () => {
    const { wrapper } = await pasang(`/pegawai/${NIP}?tab=jabatan`)
    expect(wrapper.get('[data-testid="riwayat-panel-toggle"]').attributes('aria-expanded')).toBe('true')
    expect(wrapper.get('[role="tab"][aria-selected="true"]').text()).toBe('Riwayat Jabatan')
    expect(wrapper.find('[data-testid="riwayat-terpilih"] [data-testid="riwayat-section-jabatan"]').exists()).toBe(true)
  })

  it('keyboard: roving tabindex, panah kanan/bawah/kiri, Home/End memindah fokus; Enter memilih', async () => {
    const { wrapper, router } = await pasang(`/pegawai/${NIP}?tab=jabatan`)
    const t = () => petak(wrapper)
    expect(t().map((x) => x.attributes('tabindex'))).toEqual(['-1', '0', '-1', '-1'])
    ;(t()[1].element as HTMLElement).focus()
    await t()[1].trigger('keydown', { key: 'ArrowRight' })
    await flushPromises()
    expect(document.activeElement).toBe(t()[2].element)
    await t()[2].trigger('keydown', { key: 'End' })
    await flushPromises()
    expect(document.activeElement).toBe(t()[3].element)
    await t()[3].trigger('keydown', { key: 'ArrowDown' })
    await flushPromises()
    expect(document.activeElement).toBe(t()[0].element)
    await t()[0].trigger('keydown', { key: 'ArrowLeft' })
    await flushPromises()
    expect(document.activeElement).toBe(t()[3].element)
    await t()[3].trigger('keydown', { key: 'Home' })
    await flushPromises()
    expect(document.activeElement).toBe(t()[0].element)
    // Fokus saja tidak memilih (aktivasi manual): pilihan baru lewat klik / Enter (tombol asli).
    expect(router.currentRoute.value.query.tab).toBe('jabatan')
    await t()[0].trigger('click')
    await flushPromises()
    expect(router.currentRoute.value.query.tab).toBe('pendidikan')
  })
})

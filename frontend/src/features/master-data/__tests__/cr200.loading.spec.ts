/**
 * CR-200 (B, diminta Horii 01-12) — loading Master Data: tiga keadaan (memuat / kosong / ada data). State "belum ada
 * data" + Tambah hanya sesudah respons daftar master aktif berisi 0 baris; render pertama dan pindah master tidak
 * memunculkan no-data dini atau daftar master lama; kerangka penuh (menu, filter, tabel, tempat CTA) selama meta dimuat.
 */
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { nextTick } from 'vue'
import { createMemoryHistory, createRouter } from 'vue-router'

vi.mock('../services/master.service', () => ({
  masterService: { meta: vi.fn(), list: vi.fn(), options: vi.fn(), remove: vi.fn(), reorder: vi.fn(), setStatus: vi.fn() },
}))

import { masterService } from '../services/master.service'
import type { MasterListResponse, MasterMeta, MasterRow } from '../types'
import MasterDataView from '../views/MasterDataView.vue'

function metaOf(key: string, label: string): MasterMeta {
  return {
    key,
    label,
    primary_key: 'kode',
    id_max_length: 10,
    id_digits: null,
    auto_increment: false,
    name_field: 'nama',
    name_label: 'Nama',
    name_max_length: 100,
    has_order: false,
    has_status: true,
    parent: null,
    fields: [],
  }
}

const metas: MasterMeta[] = [metaOf('agama', 'Agama'), metaOf('provinsi', 'Provinsi')]
const baris = (kode: string, nama: string): MasterRow => ({ kode, nama, status: '1' })
const hasil = (items: MasterRow[]): MasterListResponse => ({ items, total: items.length, page: 1, per_page: 20 })

function tunda<T>() {
  let selesai!: (v: T) => void
  const janji = new Promise<T>((r) => (selesai = r))
  return { janji, selesai }
}

/** Catat apakah sebuah testid PERNAH dipasang ke DOM (termasuk kedipan satu render yang sudah hilang lagi). */
function pantauMuncul(testid: string) {
  let pernah = false
  const obs = new MutationObserver((records) => {
    for (const r of records)
      for (const n of r.addedNodes)
        if (n instanceof Element && (n.matches(`[data-testid="${testid}"]`) || n.querySelector(`[data-testid="${testid}"]`))) pernah = true
  })
  obs.observe(document.body, { childList: true, subtree: true })
  return { pernah: () => pernah, henti: () => obs.disconnect() }
}

async function pasang(entity = '') {
  const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/master/:entity?', name: 'master-data', component: MasterDataView }] })
  await router.push(`/master/${entity}`)
  await router.isReady()
  return mount(MasterDataView, { global: { plugins: [router] }, attachTo: document.body })
}

beforeEach(() => {
  vi.mocked(masterService.options).mockResolvedValue([])
})
afterEach(() => {
  document.body.innerHTML = ''
  vi.mocked(masterService.meta).mockReset()
  vi.mocked(masterService.list).mockReset()
})
enableAutoUnmount(afterEach)

describe('Master Data — loading tanpa no-data dini (CR-200 B)', () => {
  it('B1: selama meta dimuat tampil kerangka penuh (menu, filter + tabel, tempat CTA), bukan menu kosong / no-data', async () => {
    const meta = tunda<MasterMeta[]>()
    vi.mocked(masterService.meta).mockReturnValue(meta.janji)
    const w = await pasang()
    await nextTick()

    expect(w.findAll('[data-testid="master-nav-skeleton"]').length).toBeGreaterThan(0)
    expect(w.get('[data-testid="master-nav"]').attributes('aria-busy')).toBe('true')
    expect(w.find('[data-testid="master-data-skeleton"] [data-ui="table-skeleton"]').exists()).toBe(true)
    expect(w.find('[data-testid="master-add-placeholder"]').exists()).toBe(true)
    expect(w.find('[data-testid="master-add"]').exists()).toBe(false)
    expect(w.find('[data-testid="master-empty"]').exists()).toBe(false)

    meta.selesai(metas)
    vi.mocked(masterService.list).mockResolvedValue(hasil([baris('1', 'Satu')]))
    await flushPromises()
    expect(w.find('[data-testid="master-nav-skeleton"]').exists()).toBe(false)
    expect(w.find('[data-testid="master-data-skeleton"]').exists()).toBe(false)
    expect(w.find('[data-testid="master-nav"]').attributes('aria-busy')).toBeUndefined()
    expect(w.get('[data-testid="master-add"]').text()).toContain('Tambah Agama')
  })

  it('B2: render pertama tidak pernah no-data; no-data + Tambah baru muncul sesudah respons 0 baris', async () => {
    vi.mocked(masterService.meta).mockResolvedValue(metas)
    const daftar = tunda<MasterListResponse>()
    vi.mocked(masterService.list).mockReturnValue(daftar.janji)
    const kosong = pantauMuncul('master-empty')
    const w = await pasang('agama')

    // Setiap tick sampai meta tiba dan daftar diminta: tidak ada state kosong.
    for (let i = 0; i < 5; i++) {
      expect(w.find('[data-testid="master-empty"]').exists()).toBe(false)
      await nextTick()
    }
    await flushPromises()
    expect(w.find('[data-testid="master-empty"]').exists()).toBe(false)
    expect(w.find('[data-testid="master-loading"] [data-ui="table-skeleton"]').exists()).toBe(true)
    await new Promise((r) => setTimeout(r, 0))
    expect(kosong.pernah()).toBe(false)
    kosong.henti()

    daftar.selesai(hasil([]))
    await flushPromises()
    expect(w.find('[data-testid="master-loading"]').exists()).toBe(false)
    expect(w.get('[data-testid="master-empty"]').text()).toContain('Tambah Agama')
  })

  it('B2: pindah master langsung ke "memuat" — tanpa no-data dini dan tanpa daftar master lama di bawah judul baru', async () => {
    vi.mocked(masterService.meta).mockResolvedValue(metas)
    vi.mocked(masterService.list).mockResolvedValueOnce(hasil([baris('1', 'Islam')]))
    const w = await pasang('agama')
    await flushPromises()
    expect(w.text()).toContain('Islam')

    const daftar = tunda<MasterListResponse>()
    vi.mocked(masterService.list).mockReturnValue(daftar.janji)
    const kosong = pantauMuncul('master-empty')
    await w.get('[data-testid="master-nav-provinsi"]').trigger('click')
    // Render pertama sesudah klik: sudah memuat, daftar Agama hilang, belum ada state kosong.
    await nextTick()
    expect(w.find('[data-testid="master-loading"]').exists()).toBe(true)
    expect(w.find('[data-testid="master-empty"]').exists()).toBe(false)
    expect(w.text()).not.toContain('Islam')
    await flushPromises()
    expect(w.find('[data-testid="master-empty"]').exists()).toBe(false)
    await new Promise((r) => setTimeout(r, 0))
    expect(kosong.pernah()).toBe(false)
    kosong.henti()

    daftar.selesai(hasil([]))
    await flushPromises()
    expect(w.get('[data-testid="master-empty"]').text()).toContain('Tambah Provinsi')
  })

  it('B2: respons master lama yang datang terlambat dibuang (tidak menimpa master baru)', async () => {
    vi.mocked(masterService.meta).mockResolvedValue(metas)
    const lama = tunda<MasterListResponse>()
    const baru = tunda<MasterListResponse>()
    vi.mocked(masterService.list).mockReturnValueOnce(lama.janji).mockReturnValueOnce(baru.janji)
    const w = await pasang('agama')
    await flushPromises()
    await w.get('[data-testid="master-nav-provinsi"]').trigger('click')
    await flushPromises()

    baru.selesai(hasil([baris('31', 'Provinsi Contoh')]))
    await flushPromises()
    lama.selesai(hasil([baris('1', 'Islam')]))
    await flushPromises()
    expect(w.text()).toContain('Provinsi Contoh')
    expect(w.text()).not.toContain('Islam')
    expect(w.find('[data-testid="master-loading"]').exists()).toBe(false)
  })
})

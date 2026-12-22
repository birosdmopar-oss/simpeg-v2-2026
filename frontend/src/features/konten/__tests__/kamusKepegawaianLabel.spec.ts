/**
 * CR-222 — label pengguna "DIBO" diganti "Kamus Kepegawaian" (nama menu legacy `hr/dibo`); judul halaman baca kini sama dengan nama menu (CR-357);
 * judul legacy "Kamus Digital Kepegawaian" tidak dipakai lagi. Rute, nama rute, kunci menu, API, dan testid TIDAK berubah.
 */
import { flushPromises, mount } from '@vue/test-utils'
import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'

import { beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('../services/konten.service', () => ({
  diboBacaService: { list: vi.fn(), jenis: vi.fn(), unduh: vi.fn() },
}))

import { Role } from '@/features/auth/types'
import { buildNav } from '@/shared/layouts/nav.config'

import { kontenRoutes } from '../routes.konten'
import { diboBacaService } from '../services/konten.service'
import DiboBacaView from '../views/DiboBacaView.vue'

const svc = vi.mocked(diboBacaService)

type Item = { key: string; label: string; to?: unknown; children?: Item[] }
const semuaItem = (): Item[] => {
  const hasil: Item[] = []
  const telusur = (daftar: Item[]) => {
    for (const i of daftar) {
      hasil.push(i)
      if (i.children) telusur(i.children)
    }
  }
  for (const grup of buildNav(Role.SUPER_ADMIN)) telusur(grup.items as unknown as Item[])
  return hasil
}

describe('CR-222: label Kamus Kepegawaian', () => {
  beforeEach(() => {
    svc.jenis.mockResolvedValue([])
    svc.list.mockResolvedValue({ items: [], total: 0 })
  })

  it('menu: kunci dan tujuan tetap, labelnya "Kamus Kepegawaian" / "Jenis Kamus Kepegawaian"', () => {
    const item = semuaItem()
    const menurutKunci = (k: string) => item.find((i) => i.key === k)
    expect(menurutKunci('konten-dibo-baca')?.label).toBe('Kamus Kepegawaian')
    expect(menurutKunci('konten-dibo-baca')?.to).toEqual({ name: 'konten-dibo' })
    expect(menurutKunci('konten-dibo')?.label).toBe('Kamus Kepegawaian')
    expect(menurutKunci('konten-dibo')?.to).toEqual({ name: 'konten-dibo-kelola' })
    expect(menurutKunci('konten-dibo-jenis')?.label).toBe('Jenis Kamus Kepegawaian')
    expect(menurutKunci('konten-dibo-jenis')?.to).toEqual({ name: 'konten-dibo-jenis' })
    expect(item.some((i) => /dibo/i.test(i.label))).toBe(false)
  })

  it('rute: path dan nama tetap; meta.title (breadcrumb) memakai nama baru', () => {
    const menurutNama = (n: string) => kontenRoutes.find((r) => r.name === n)
    expect(menurutNama('konten-dibo')).toMatchObject({ path: '/dibo', meta: { title: 'Kamus Kepegawaian' } })
    expect(menurutNama('konten-dibo-kelola')).toMatchObject({ path: '/konten/dibo', meta: { title: 'Kelola Kamus Kepegawaian' } })
    expect(menurutNama('konten-dibo-jenis')).toMatchObject({ path: '/konten/dibo-jenis', meta: { title: 'Jenis Kamus Kepegawaian' } })
    expect(kontenRoutes.some((r) => /dibo/i.test(String(r.meta?.title ?? '')))).toBe(false)
  })

  it('halaman baca: judul "Kamus Kepegawaian" (CR-357), pesan kosong tanpa kata DIBO; testid tetap', async () => {
    const w = mount(DiboBacaView)
    await flushPromises()
    expect(w.get('[data-testid="konten-dibo-baca"] h1').text()).toBe('Kamus Kepegawaian')
    expect(w.get('[data-testid="dibo-kosong"]').text()).toBe('Belum ada kamus kepegawaian yang cocok.')
    expect(w.text()).not.toMatch(/dibo/i)
    w.unmount()
  })

  it('teks kelola, form, dan master jenis memakai nama baru; tidak ada "DIBO" di teks templat/pesan', () => {
    const baca = (p: string) => readFileSync(resolve(__dirname, '..', p), 'utf-8')
    const kelola = baca('views/DiboKelolaView.vue')
    for (const teks of [
      '>Kelola Kamus Kepegawaian</h1>',
      'Tambah Kamus Kepegawaian',
      "'Kamus kepegawaian diperbarui.' : 'Kamus kepegawaian ditambahkan.'",
      "'Kamus kepegawaian dinonaktifkan.'",
      "'Kamus kepegawaian diaktifkan.'",
      "'Kamus kepegawaian dipulihkan.'",
      'title="Hapus kamus kepegawaian ini?"',
      '`Aksi untuk kamus kepegawaian ${row.nomor}`',
    ]) {
      expect(kelola).toContain(teks)
    }
    expect(baca('components/DiboFormDialog.vue')).toContain("isEdit ? 'Ubah Kamus Kepegawaian' : 'Tambah Kamus Kepegawaian'")
    expect(baca('views/MasterKontenView.vue')).toContain("'Jenis Kamus Kepegawaian'")

    // Di luar komentar, kata "DIBO" (huruf besar = teks untuk pengguna) tidak tersisa di berkas-berkas ini.
    for (const p of ['views/DiboBacaView.vue', 'views/DiboKelolaView.vue', 'components/DiboFormDialog.vue', 'views/MasterKontenView.vue', 'routes.konten.ts']) {
      const tanpaKomentar = baca(p)
        .replace(/<!--[\s\S]*?-->/g, '')
        .replace(/\/\*[\s\S]*?\*\//g, '')
        .replace(/^\s*\/\/.*$/gm, '')
      expect(tanpaKomentar, p).not.toMatch(/DIBO/)
    }
  })
})

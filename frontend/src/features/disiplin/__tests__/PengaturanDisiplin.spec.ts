/**
 * MAKE-511 — Pengaturan Disiplin (A; PRD §7.10): AC-D10.1 urutan ⋮ AGENTS.md §1 (Edit → Aktifkan/Nonaktifkan → Hapus) dan
 * Hapus nonaktif berketerangan; AC-D10.2 label "Kebijakan internal" pada P05/P08 + simpan per baris lewat ConfirmDialog (422 di
 * baris); AC-D10.4 Tambah petugas memakai pencarian kandidat (bukan input NIP polos); jenis hukuman terkunci → isian nonaktif
 * dengan tooltip "Sudah dipakai kasus". Data fiktif.
 */
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('../services/disiplin.service', async (asli) => {
  const mod = await asli<typeof import('../services/disiplin.service')>()
  return {
    ...mod,
    disiplinService: {
      parameter: vi.fn(),
      ubahParameter: vi.fn(),
      petugas: vi.fn(),
      kandidatPetugas: vi.fn(),
      tambahPetugas: vi.fn(),
      statusPetugas: vi.fn(),
      hapusPetugas: vi.fn(),
      jenisHukuman: vi.fn(),
      simpanJenisHukuman: vi.fn(),
      statusJenisHukuman: vi.fn(),
      matriks: vi.fn(),
      simpanMatriks: vi.fn(),
      hapusMatriks: vi.fn(),
      kodeAlasan: vi.fn(),
      jenisDokumen: vi.fn(),
    },
  }
})
vi.mock('@/features/master-data/services/master.service', () => ({ masterService: { options: vi.fn().mockResolvedValue([{ id: '71', nama: 'Teguran lisan', parent: '1' }]) } }))

import PengaturanJenisHukuman from '../components/pengaturan/PengaturanJenisHukuman.vue'
import PengaturanMatriks from '../components/pengaturan/PengaturanMatriks.vue'
import PengaturanParameter from '../components/pengaturan/PengaturanParameter.vue'
import PengaturanPetugas from '../components/pengaturan/PengaturanPetugas.vue'
import PilihKandidatPetugas from '../components/pengaturan/PilihKandidatPetugas.vue'
import { tabPengaturanDariParam } from '../routes.disiplin'
import { disiplinService } from '../services/disiplin.service'
import type { JenisHukumanAdmin, MatriksKewenangan, ParameterDisiplin, Petugas } from '../types'
import PengaturanView from '../views/PengaturanView.vue'

import { galatApi } from './galatApi'
import { routerUji, STUB_KERANGKA } from './fixture'

const svc = vi.mocked(disiplinService)
const q = <T extends Element = HTMLElement>(sel: string) => document.body.querySelector<T>(sel)
const qs = (sel: string) => [...document.body.querySelectorAll<HTMLElement>(sel)]
const tombol = (t: string) => qs('button').find((b) => b.textContent?.replace(/\s+/g, ' ').trim() === t)

async function pasang(komponen: object, props: Record<string, unknown> = {}) {
  const router = routerUji()
  await router.push('/disiplin/pengaturan/parameter')
  const w = mount(komponen, { props, global: { plugins: [router], stubs: STUB_KERANGKA }, attachTo: document.body })
  await flushPromises()
  return { w, router }
}

/** Buka menu ⋮ lalu kembalikan `data-action` item yang tampil (pola test tabel lain). */
async function aksi(testid: string): Promise<HTMLElement[]> {
  const pemicu = q<HTMLElement>(`[data-testid="${testid}"]`)!
  pemicu.dispatchEvent(new MouseEvent('pointerdown', { bubbles: true, button: 0 }))
  pemicu.click()
  await flushPromises()
  return qs('[data-action]')
}

const parameter = (kode: string, internal: boolean, nilai = 3): ParameterDisiplin => ({
  kode,
  nama: `Parameter ${kode}`,
  nilai,
  satuan: 'hari_kerja',
  acuan: internal ? 'Kebijakan internal, bukan ketentuan SK 116/2026' : 'SK Sesmen 116/2026',
  kebijakan_internal: internal,
  diubah_pada: null,
})

const petugas = (id: number, u: Partial<Petugas> = {}): Petugas => ({
  id,
  id_pengguna: 100 + id,
  label: `19800101200604100${id} - Petugas ${id} - Analis SDM`,
  nip: `19800101200604100${id}`,
  nama: `Petugas ${id}`,
  jabatan: 'Analis SDM',
  unit: 'Biro SDMO',
  peran: 'pic',
  status: 1,
  akun_memenuhi_syarat: true,
  bisa_hapus: true,
  alasan_tidak_bisa_hapus: null,
  dibuat_pada: null,
  diubah_pada: null,
  ...u,
})

const jenis = (u: Partial<JenisHukumanAdmin> = {}): JenisHukumanAdmin => ({
  id: 4,
  untuk: 'PNS',
  tingkat: 'sedang',
  kelompok: 'berlaku',
  nama: 'Penundaan kenaikan gaji berkala selama 1 tahun',
  dasar: 'PP 53/2010 Ps 7 ayat (3) huruf a',
  masa_bulan: 12,
  persen_tunkin: null,
  upaya: 'keberatan',
  blokir_kgb_pangkat: true,
  blokir_promosi: true,
  berdampak_keuangan: false,
  keterangan_keuangan: null,
  pemberhentian: false,
  status: 1,
  id_jenis_hukdis: null,
  order: 4,
  terkunci: false,
  kolom_terkunci: [],
  ...u,
})

const matriks = (id: number, u: Partial<MatriksKewenangan> = {}): MatriksKewenangan => ({
  id,
  penetap: `Kepala Biro Contoh ${id}`,
  level: 'jptp',
  level_label: 'JPT Pratama',
  pemutus: 'Sekretaris Kementerian Contoh',
  penetapan: 'contoh',
  penetapan_label: 'Contoh',
  order: id,
  status: 1,
  bisa_hapus: true,
  alasan_tidak_bisa_hapus: null,
  ...u,
})

beforeEach(() => vi.clearAllMocks())
afterEach(() => {
  document.body.innerHTML = ''
})
enableAutoUnmount(afterEach)

describe('PengaturanView', () => {
  it('lima tab urut v31; tab URL tidak dikenal → parameter', async () => {
    svc.parameter.mockResolvedValue([])
    await pasang(PengaturanView, { tab: 'parameter' })
    expect(qs('[role="tab"]').map((t) => t.textContent?.trim())).toEqual([
      'Parameter tenggat',
      'Petugas dan peran',
      'Jenis hukuman',
      'Matriks kewenangan',
      'Kode alasan dan jenis dokumen',
    ])
    expect(tabPengaturanDariParam('hukuman')).toBe('hukuman')
    expect(tabPengaturanDariParam('lain')).toBe('parameter')
    expect(tabPengaturanDariParam(undefined)).toBe('parameter')
  })
})

describe('Parameter tenggat', () => {
  it('AC-D10.2 label Kebijakan internal pada P05/P08; simpan per baris lewat ConfirmDialog; 422 tampil di baris', async () => {
    svc.parameter.mockResolvedValue([parameter('P02', false), parameter('P05', true), parameter('P08', true, 10)])
    await pasang(PengaturanParameter)
    expect(q('[data-testid="disiplin-parameter-internal-P05"]')?.textContent?.trim()).toBe('Kebijakan internal')
    expect(q('[data-testid="disiplin-parameter-internal-P08"]')).not.toBeNull()
    expect(q('[data-testid="disiplin-parameter-internal-P02"]')).toBeNull()
    const simpan = q<HTMLButtonElement>('[data-testid="disiplin-parameter-simpan-P08"]')!
    expect(simpan.getAttribute('aria-label')).toBe('Simpan P08')
    expect(simpan.disabled || simpan.getAttribute('aria-disabled') === 'true').toBe(true)

    const input = q<HTMLInputElement>('[data-testid="disiplin-parameter-nilai-P08"] input')!
    input.value = '12'
    input.dispatchEvent(new Event('input'))
    await flushPromises()
    svc.ubahParameter.mockRejectedValueOnce(galatApi(422, { message: 'Data tidak valid.', errors: { nilai: 'Nilai minimal 1.' } }))
    q<HTMLButtonElement>('[data-testid="disiplin-parameter-simpan-P08"]')!.click()
    await flushPromises()
    expect(svc.ubahParameter).not.toHaveBeenCalled()
    tombol('Ya, simpan')!.click()
    await flushPromises()
    expect(svc.ubahParameter).toHaveBeenCalledWith('P08', 12)
    expect(q('[data-testid="disiplin-parameter-nilai-P08"]')!.textContent).toContain('Nilai minimal 1.')
  })
})

describe('Petugas dan peran', () => {
  it('AC-D10.1 ⋮: Nonaktifkan lalu Hapus (danger); Hapus nonaktif dengan keterangan bila pernah menangani; ConfirmDialog', async () => {
    svc.petugas.mockResolvedValue({
      items: [petugas(1), petugas(2, { status: 2, bisa_hapus: false, alasan_tidak_bisa_hapus: 'Petugas pernah menangani kasus; cukup nonaktifkan.' })],
      total: 2,
      page: 1,
      per_page: 20,
    })
    svc.statusPetugas.mockResolvedValue(petugas(1, { status: 2 }))
    await pasang(PengaturanPetugas)
    expect(q('[data-testid="disiplin-petugas-actions-1"]')!.getAttribute('aria-label')).toBe('Aksi untuk Petugas 1')
    expect((await aksi('disiplin-petugas-actions-1')).map((e) => e.getAttribute('data-action'))).toEqual(['nonaktifkan', 'hapus'])
    q<HTMLElement>('[data-action="nonaktifkan"]')!.click()
    await flushPromises()
    expect(svc.statusPetugas).not.toHaveBeenCalled()
    tombol('Ya, lanjutkan')!.click()
    await flushPromises()
    expect(svc.statusPetugas).toHaveBeenCalledWith(1, 2)

    const item = await aksi('disiplin-petugas-actions-2')
    expect(item.map((e) => e.getAttribute('data-action'))).toEqual(['aktifkan', 'hapus'])
    const hapus = item.find((e) => e.getAttribute('data-action') === 'hapus')!
    expect(hapus.getAttribute('aria-disabled')).toBe('true')
    expect(document.body.textContent).toContain('pernah menangani kasus')
  })

  it('CR-407 kolom Pegawai/Jabatan memakai nama, jabatan, unit dari server (tanpa mengurai label); akun tanpa data pegawai → label', async () => {
    svc.petugas.mockResolvedValue({
      items: [
        petugas(1, { label: 'label lama yang tidak diurai', nama: 'Sari Contoh, S.E.', jabatan: 'Kepala Subbagian - Kepegawaian', unit: 'Biro SDMO' }),
        petugas(2, { label: 'Akun Integrasi', nip: null, nama: null, jabatan: null, unit: null }),
      ],
      total: 2,
      page: 1,
      per_page: 20,
    })
    await pasang(PengaturanPetugas)
    const baris1 = q('[data-testid="disiplin-petugas-baris-1"]')!
    expect(baris1.textContent).toContain('Sari Contoh, S.E.')
    expect(baris1.textContent).toContain('Kepala Subbagian - Kepegawaian')
    expect(baris1.textContent).toContain('Biro SDMO')
    expect(baris1.textContent).not.toContain('label lama')
    expect(q('[data-testid="disiplin-petugas-actions-1"]')!.getAttribute('aria-label')).toBe('Aksi untuk Sari Contoh, S.E.')
    const baris2 = q('[data-testid="disiplin-petugas-baris-2"]')!
    expect(baris2.textContent).toContain('Akun Integrasi')
    expect(q('[data-testid="disiplin-petugas-actions-2"]')!.getAttribute('aria-label')).toBe('Aksi untuk Akun Integrasi')
  })

  it('AC-D10.4 Tambah petugas: pencarian kandidat (min. 3 huruf, jabatan · unit), kartu + Ganti, tanpa input NIP polos; konfirmasi → POST', async () => {
    svc.petugas.mockResolvedValue({ items: [], total: 0, page: 1, per_page: 20 })
    svc.kandidatPetugas.mockResolvedValue([{ id_pengguna: 55, label: 'x', nip: '199002022020011002', nama: 'Sari Contoh', jabatan: 'Analis SDM', unit: 'Biro SDMO' }])
    svc.tambahPetugas.mockResolvedValue(petugas(9))
    const { w } = await pasang(PengaturanPetugas)
    q<HTMLButtonElement>('[data-testid="disiplin-petugas-tambah"]')!.click()
    await flushPromises()
    const dialog = q('[data-testid="disiplin-petugas-dialog"]')!
    expect(dialog.querySelector('input[role="combobox"]')).not.toBeNull()
    expect(dialog.querySelector('input[name="nip"], input[inputmode="numeric"]')).toBeNull()
    // Validasi sisi klien: tanpa pegawai → galat di kotak cari.
    q<HTMLButtonElement>('[data-testid="disiplin-petugas-simpan"]')!.click()
    await flushPromises()
    expect(q('[data-testid="disiplin-petugas-kandidat-galat"]')?.textContent).toContain('Pilih pegawai')

    const pemilih = w.findComponent(PilihKandidatPetugas)
    pemilih.vm.$emit('update:kandidat', { id_pengguna: 55, label: 'x', nip: '199002022020011002', nama: 'Sari Contoh', jabatan: 'Analis SDM', unit: 'Biro SDMO' })
    await flushPromises()
    expect(q('[data-testid="disiplin-petugas-kandidat-kartu"]')!.textContent).toContain('Biro SDMO')
    expect(q('[data-testid="disiplin-petugas-kandidat-ganti"]')).not.toBeNull()
    q<HTMLButtonElement>('[data-testid="disiplin-petugas-simpan"]')!.click()
    await flushPromises()
    tombol('Ya, lanjutkan')!.click()
    await flushPromises()
    expect(svc.tambahPetugas).toHaveBeenCalledWith(55, 'pic')
  })
})

describe('Jenis hukuman dan matriks', () => {
  it('⋮ Edit → Nonaktifkan; jenis terkunci: isian terkunci nonaktif dengan tooltip "Sudah dipakai kasus"', async () => {
    svc.jenisHukuman.mockResolvedValue({
      items: [jenis({ terkunci: true, kolom_terkunci: ['untuk', 'tingkat', 'kelompok', 'nama', 'masa_bulan', 'persen_tunkin', 'upaya', 'blokir_kgb_pangkat', 'blokir_promosi', 'berdampak_keuangan', 'pemberhentian'] })],
      total: 1,
      page: 1,
      per_page: 50,
    })
    svc.simpanJenisHukuman.mockResolvedValue(jenis())
    await pasang(PengaturanJenisHukuman)
    expect(q('[data-testid="disiplin-hukuman-terkunci-4"]')?.textContent).toBe('Sudah dipakai kasus')
    expect((await aksi('disiplin-hukuman-actions-4')).map((e) => e.getAttribute('data-action'))).toEqual(['edit', 'nonaktifkan'])
    q<HTMLElement>('[data-action="edit"]')!.click()
    await flushPromises()
    const nama = q<HTMLInputElement>('[data-testid="disiplin-hukuman-nama"] input')!
    expect(nama.disabled).toBe(true)
    const pembungkus = nama.closest('[role="group"]')!
    expect(pembungkus.getAttribute('data-tooltip')).toBe('Sudah dipakai kasus')
    expect(pembungkus.getAttribute('tabindex')).toBe('0')
    // Dasar hukum tetap dapat diubah.
    expect(q<HTMLInputElement>('[data-testid="disiplin-hukuman-dasar"] input')!.disabled).toBe(false)
    tombol('Simpan perubahan')!.click()
    await flushPromises()
    tombol('Ya, lanjutkan')!.click()
    await flushPromises()
    expect(svc.simpanJenisHukuman).toHaveBeenCalledWith(4, expect.objectContaining({ nama: 'Penundaan kenaikan gaji berkala selama 1 tahun', masa_bulan: 12, status: 1 }))
  })

  it('matriks ⋮ Edit → Nonaktifkan → Hapus; Hapus nonaktif bila dipakai analisis kasus', async () => {
    svc.matriks.mockResolvedValue([matriks(1), matriks(2, { bisa_hapus: false, alasan_tidak_bisa_hapus: 'Baris dipakai analisis kasus.' })])
    svc.hapusMatriks.mockResolvedValue(undefined)
    await pasang(PengaturanMatriks)
    expect((await aksi('disiplin-matriks-actions-1')).map((e) => e.getAttribute('data-action'))).toEqual(['edit', 'nonaktifkan', 'hapus'])
    q<HTMLElement>('[data-action="hapus"]')!.click()
    await flushPromises()
    tombol('Ya, hapus')!.click()
    await flushPromises()
    expect(svc.hapusMatriks).toHaveBeenCalledWith(1)
    const item = await aksi('disiplin-matriks-actions-2')
    expect(item.find((e) => e.getAttribute('data-action') === 'hapus')!.getAttribute('aria-disabled')).toBe('true')
  })
})

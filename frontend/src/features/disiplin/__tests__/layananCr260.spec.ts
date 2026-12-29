/**
 * CR-260 — klien API & fungsi murni: pencarian pegawai (K-35) memanggil endpoint Disiplin; unduhan berkas memakai helper
 * bersama tetapi URL-nya endpoint Disiplin `kasus/{id}/dokumen/{idDokumen}/berkas` (akses dicek AksesKasus, bukan izin
 * kepegawaian, K-38); `patchRegistrasi` (K-36) dan `periksaRegistrasi`; semua layar Disiplin di dalam RedesignShell.
 */
import { beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('@/lib/axios', async (asli) => {
  const mod = await asli<typeof import('@/lib/axios')>()
  return { ...mod, api: { get: vi.fn(), post: vi.fn(), patch: vi.fn() } }
})

import { api } from '@/lib/axios'

import { createMemoryHistory, createRouter } from 'vue-router'

import { isianDariKasus, patchRegistrasi, periksaRegistrasi } from '../kasus'
import { arahAwalDisiplin, disiplinRoutes } from '../routes.disiplin'
import { disiplinService } from '../services/disiplin.service'

import { detailKasus } from './fixture'

const get = vi.mocked(api.get)

beforeEach(() => vi.clearAllMocks())

describe('CR-260 klien API', () => {
  it('K-35: cariPegawai → GET /disiplin/pegawai?q=&untuk=, kata di-trim', async () => {
    get.mockResolvedValueOnce({ data: { items: [{ nip: '1', nama: 'Budi Contoh', jabatan: null, unit: null }] } } as never)
    const hasil = await disiplinService.cariPegawai('  budi ', 'terlapor')
    expect(get).toHaveBeenCalledWith('/disiplin/pegawai', { params: { q: 'budi', untuk: 'terlapor' } })
    expect(hasil).toHaveLength(1)
  })

  it('CR-261: pencarian pelapor tanpa `untuk` (pelapor tidak disaring)', async () => {
    get.mockResolvedValueOnce({ data: { items: [] } } as never)
    await disiplinService.cariPegawai('siti', 'pelapor')
    expect(get).toHaveBeenCalledWith('/disiplin/pegawai', { params: { q: 'siti' } })
  })

  it('K-38: unduh berkas lewat endpoint Disiplin (blob), bukan URL/izin kepegawaian', async () => {
    const blob = new Blob(['%PDF'], { type: 'application/pdf' })
    get.mockResolvedValueOnce({ data: blob, headers: { 'content-disposition': 'attachment; filename="D1.2.pdf"' } } as never)
    const hasil = await disiplinService.unduhBerkas(7, { id: 3, nama_berkas: 'sumber.pdf' })
    expect(get).toHaveBeenCalledWith('/disiplin/kasus/7/dokumen/3/berkas', { params: undefined, responseType: 'blob' })
    expect(hasil.nama).toBe('D1.2.pdf')
  })
})

describe('CR-260 isian Tahap 1', () => {
  const kasus = detailKasus({ kasus: { tahap: 1, nomor_sumber: 'ND-1', asal_bukti: null } }).kasus

  it('K-36: patchRegistrasi hanya kolom berubah; pelapor hanya bila diganti', () => {
    const awal = isianDariKasus(kasus)
    expect(patchRegistrasi(awal, { ...awal }, false)).toEqual({})
    expect(patchRegistrasi(awal, { ...awal, uraian: ' Baru ', sumber: 2 }, false)).toEqual({ uraian: 'Baru', sumber: 2 })
    expect(patchRegistrasi(awal, { ...awal, pelapor_jenis: 'pegawai', nip_pelapor: '199001012020121001' }, true)).toEqual({
      pelapor_jenis: 'pegawai',
      nip_pelapor: '199001012020121001',
      pelapor_nama: null,
      pelapor_kontak: null,
    })
  })

  it('periksaRegistrasi: pelapor tersimpan tidak diwajibkan ulang; terlapor wajib dipilih', () => {
    const awal = isianDariKasus(kasus)
    expect(periksaRegistrasi(awal, '2026-12-31', true)).toEqual({})
    expect(periksaRegistrasi({ ...awal, nip_terlapor: '' }, '2026-12-31', true)).toEqual({ nip_terlapor: 'Terlapor wajib dipilih dari pencarian pegawai.' })
    expect(periksaRegistrasi({ ...awal, nip_pelapor: '' }, '2026-12-31', false).nip_pelapor).toBe('Pelapor wajib dipilih dari pencarian pegawai.')
  })
})

describe('CR-260 route Disiplin di dalam RedesignShell', () => {
  const router = createRouter({ history: createMemoryHistory(), routes: [...disiplinRoutes, { path: '/403', name: 'forbidden', component: { template: '<div />' } }] })

  it('setiap layar Disiplin = rute tingkat atas `/disiplin/...` (anak langsung layout CR-310); meta & nama route tetap', () => {
    for (const [path, nama] of [
      ['/disiplin/tugas', 'disiplin-tugas'],
      ['/disiplin/kasus', 'disiplin-kasus'],
      ['/disiplin/kasus/7', 'disiplin-kasus-detail'],
      ['/disiplin/registrasi', 'disiplin-registrasi'],
    ] as const) {
      const r = router.resolve(path)
      expect(r.name).toBe(nama)
      expect(r.matched).toHaveLength(1)
      expect(r.meta.roles).toBeDefined()
    }
    expect(router.resolve('/disiplin/kasus/abc').matched).toHaveLength(0)
    for (const r of disiplinRoutes) expect(r.children, String(r.name)).toBeUndefined()
  })

  it('/disiplin diarahkan guard `arahAwalDisiplin` (petugas → Daftar Kasus, pegawai → Beranda; MAKE-509)', () => {
    const anak = disiplinRoutes.find((c) => c.path === '/disiplin')
    expect(anak?.beforeEnter).toBe(arahAwalDisiplin)
  })
})

/**
 * MAKE-505 — fungsi murni & state modul Disiplin: menu petugas (AC-D04.1), guard route (AC-D04.1), validasi berkas klien
 * (AC-D04.3), reset store saat logout (AC-D04.7), teks "Lengkapi", langkah 1–9, tenggat.
 */
import { createPinia, setActivePinia } from 'pinia'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('../services/disiplin.service', async (asli) => {
  const mod = await asli<typeof import('../services/disiplin.service')>()
  return { ...mod, disiplinService: { ...mod.disiplinService, saya: vi.fn(), referensi: vi.fn() } }
})

import { useAuthStore } from '@/features/auth/stores/auth.store'
import { Role } from '@/features/auth/types'
import { buildNav, type NavGroup } from '@/shared/layouts/nav.config'

import {
  butirLengkapi,
  dokumenSesuaiHasil,
  galatBerkas,
  hariIniLokal,
  kurangKosong,
  langkahKasus,
  statusKepegawaian,
  teksTenggat,
} from '../kasus'
import { KUNCI_GRUP_DISIPLIN, saringMenuDisiplin } from '../navBadge'
import { wajibPeran } from '../routes.disiplin'
import { bodyRegistrasi, disiplinService, kodeGalat, kurangDariGalat } from '../services/disiplin.service'
import { disiplinState, muatReferensi, muatSaya, resetDisiplin } from '../stores/disiplin'
import type { SayaDisiplin } from '../types'

import { galatApi } from './galatApi'

const svc = vi.mocked(disiplinService)
const saya = (peran: SayaDisiplin['peran'], jumlah = 0, pegawai = false): SayaDisiplin => ({
  peran,
  menu_petugas: peran.length > 0,
  menu_pegawai: pegawai,
  menu_pengaturan: false,
  jumlah_tugas: jumlah,
})
const grupDisiplin = (groups: NavGroup[]) => groups.find((g) => g.key === KUNCI_GRUP_DISIPLIN)
// eslint-disable-next-line @typescript-eslint/no-explicit-any
const jalankanGuard = (guard: ReturnType<typeof wajibPeran>) => (guard as any)({}, {}, () => undefined)

beforeEach(() => {
  resetDisiplin()
  svc.saya.mockReset()
  svc.referensi.mockReset()
})
afterEach(() => resetDisiplin())

describe('AC-D04.1 menu petugas & route', () => {
  it('buildNav memuat grup Disiplin untuk role akun petugas (role 2); Super Admin hanya Pengaturan + Jejak Audit (MAKE-511)', () => {
    expect(grupDisiplin(buildNav(Role.PEGAWAI))).toBeDefined()
    expect(grupDisiplin(buildNav(Role.SUPER_ADMIN))?.items.map((i) => i.key)).toEqual(['disiplin-pengaturan', 'disiplin-audit'])
    expect(grupDisiplin(buildNav(Role.ADMIN_SATKER))).toBeUndefined()
  })

  it('tanpa penugasan (saya belum termuat / peran kosong) grup Disiplin hilang; grup lain tetap', () => {
    const nav = buildNav(Role.PEGAWAI)
    for (const s of [null, saya([])]) {
      const hasil = saringMenuDisiplin(nav, s)
      expect(grupDisiplin(hasil)).toBeUndefined()
      expect(hasil.length).toBe(nav.length - 1)
    }
  })

  it('PIC melihat Tugas Saya (ber-badge jumlah tugas) … Laporan Semester; Biro Keuangan: Kasus Berdampak Keuangan pertama (AC-D10.6)', () => {
    const nav = buildNav(Role.PEGAWAI)
    const pic = grupDisiplin(saringMenuDisiplin(nav, saya(['pic'], 4)))!
    expect(pic.items.map((i) => i.key)).toEqual([
      'disiplin-tugas',
      'disiplin-kasus',
      'disiplin-registrasi',
      'disiplin-validasi',
      'disiplin-dashboard',
      'disiplin-laporan-semester',
    ])
    expect(pic.items[0].badge).toBe(4)
    const keu = grupDisiplin(saringMenuDisiplin(nav, saya(['keuangan'], 4)))!
    expect(keu.items.map((i) => i.key)).toEqual(['disiplin-keuangan', 'disiplin-kasus', 'disiplin-dashboard'])
    expect(keu.items.every((i) => i.badge === undefined)).toBe(true)
    // Peran ganda: PIC lalu Biro Keuangan tanpa item ganda [I].
    const ganda = grupDisiplin(saringMenuDisiplin(nav, saya(['keuangan', 'pic'], 1)))!
    expect(ganda.items.map((i) => i.key)).toEqual([
      'disiplin-tugas',
      'disiplin-kasus',
      'disiplin-registrasi',
      'disiplin-validasi',
      'disiplin-dashboard',
      'disiplin-laporan-semester',
      'disiplin-keuangan',
    ])
  })

  it('guard route: akun tanpa peran → forbidden; PIC lolos; keuangan tidak lolos route khusus PIC', async () => {
    svc.saya.mockResolvedValueOnce(saya([]))
    expect(await jalankanGuard(wajibPeran('pic'))).toEqual({ name: 'forbidden' })

    resetDisiplin()
    svc.saya.mockResolvedValueOnce(saya(['keuangan']))
    expect(await jalankanGuard(wajibPeran('pic'))).toEqual({ name: 'forbidden' })
    expect(await jalankanGuard(wajibPeran('pic', 'keuangan'))).toBe(true)

    resetDisiplin()
    svc.saya.mockResolvedValueOnce(saya(['pic']))
    expect(await jalankanGuard(wajibPeran('pic'))).toBe(true)
  })

  it('guard route: galat GET saya = fail-closed (forbidden)', async () => {
    svc.saya.mockRejectedValueOnce(galatApi(403, { code: 'bukan_petugas_aktif' }))
    expect(await jalankanGuard(wajibPeran('pic'))).toEqual({ name: 'forbidden' })
    expect(disiplinState.statusSaya).toBe('galat')
  })

  it('muatSaya di-cache; paksa memuat ulang', async () => {
    svc.saya.mockResolvedValue(saya(['pic'], 1))
    await muatSaya()
    await muatSaya()
    expect(svc.saya).toHaveBeenCalledTimes(1)
    svc.saya.mockResolvedValue(saya(['pic'], 2))
    await muatSaya(true)
    expect(disiplinState.saya?.jumlah_tugas).toBe(2)
  })
})

describe('AC-D04.7 store modul kosong sesudah logout / ganti akun', () => {
  it('clearSession() mengosongkan saya & referensi; respons yang tiba sesudahnya dibuang', async () => {
    setActivePinia(createPinia())
    svc.saya.mockResolvedValue(saya(['pic'], 3))
    svc.referensi.mockResolvedValue({ sumber: [], pola: [], kewenangan: [], kode_alasan: [], jenis_dokumen: [] })
    await muatSaya()
    await muatReferensi()
    expect(disiplinState.saya).not.toBeNull()
    expect(disiplinState.referensi).not.toBeNull()

    let lepas: (v: SayaDisiplin) => void = () => undefined
    svc.saya.mockReturnValueOnce(new Promise((r) => (lepas = r)))
    const tertunda = muatSaya(true)

    useAuthStore().clearSession()
    expect(disiplinState.saya).toBeNull()
    expect(disiplinState.referensi).toBeNull()
    expect(disiplinState.statusSaya).toBe('awal')

    lepas(saya(['pic'], 9))
    await tertunda
    expect(disiplinState.saya).toBeNull()
  })
})

describe('AC-D04.3 validasi berkas klien', () => {
  const berkas = (nama: string, ukuran: number) => new File([new Uint8Array(ukuran)], nama)

  it('menolak ekstensi selain pdf/jpg/jpeg/png dan berkas > 10 MB', () => {
    expect(galatBerkas(berkas('a.docx', 10), false, '').berkas).toBe('Jenis berkas tidak diizinkan (hanya pdf, jpg, jpeg, png).')
    expect(galatBerkas(berkas('a.pdf', 10 * 1024 * 1024 + 1), false, '').berkas).toBe('Ukuran berkas melebihi 10 MB.')
    expect(galatBerkas(null, false, '').berkas).toBe('Pilih berkas yang akan diunggah.')
    expect(galatBerkas(berkas('A.JPEG', 10), false, '')).toEqual({})
    expect(galatBerkas(berkas('a.pdf', 10 * 1024 * 1024), false, '')).toEqual({})
  })

  it('mengganti versi wajib alasan versi', () => {
    expect(galatBerkas(berkas('a.pdf', 10), true, '').alasan_versi).toBe('Alasan versi baru wajib dipilih.')
    expect(galatBerkas(berkas('a.pdf', 10), true, 'K02')).toEqual({})
  })
})

describe('fungsi bantu kasus', () => {
  it('butirLengkapi: dokumen dulu lalu isian berlabel; kurangKosong', () => {
    const k = { isian: ['hasil', 'benturan'], dokumen: ['D2.1', 'D2.2'] }
    expect(butirLengkapi(k)).toEqual(['dokumen D2.1, D2.2', 'hasil verifikasi', 'pernyataan benturan kepentingan'])
    expect(kurangKosong(k)).toBe(false)
    expect(kurangKosong({ isian: [], dokumen: [] })).toBe(true)
    expect(butirLengkapi(null)).toEqual([])
  })

  it('langkahKasus: tahap berjalan current; tidak dilanjutkan berhenti di tahapnya; selesai semua done', () => {
    expect(langkahKasus(2, 'berjalan').map((s) => s.state).slice(0, 3)).toEqual(['done', 'current', 'todo'])
    expect(langkahKasus(2, 'tidak_dilanjutkan').map((s) => s.state).slice(0, 3)).toEqual(['done', 'done', 'todo'])
    expect(langkahKasus(9, 'selesai').every((s) => s.state === 'done')).toBe(true)
    expect(langkahKasus(1, 'berjalan')).toHaveLength(9)
  })

  it('teksTenggat & hariIniLokal', () => {
    expect(teksTenggat('2026-03-05', 0)).toBe('5 Mar 2026')
    expect(teksTenggat('2026-03-05', 2)).toBe('5 Mar 2026 · Lewat 2 HK')
    expect(teksTenggat(null, 0)).toBe('—')
    // CR-262: tanggal + sisa hari kerja.
    expect(teksTenggat('2026-12-18', 0, 5)).toBe('18 Des 2026 · sisa 5 HK')
    expect(teksTenggat('2026-12-18', 0, 0)).toBe('18 Des 2026 · sisa 0 HK')
    expect(teksTenggat('2026-12-18', 3, null)).toBe('18 Des 2026 · Lewat 3 HK')
    // CR-266: menunggu putusan upaya administratif → tanpa tanggal/sisa/lewat.
    expect(teksTenggat('2026-12-18', 0, null, true)).toBe('Menunggu putusan')
    expect(teksTenggat('2026-12-18', 0, 5, false)).toBe('18 Des 2026 · sisa 5 HK')
    expect(hariIniLokal(new Date(2026, 0, 7))).toBe('2026-01-07')
  })

  it('CR-262: dokumen Tahap 2 mengikuti hasil verifikasi', () => {
    const tampil = (hasil: string | null) => ['D2.1', 'D2.2', 'D2.3'].filter((k) => dokumenSesuaiHasil(2, k, hasil))
    expect(tampil(null)).toEqual(['D2.1'])
    expect(tampil('lanjut')).toEqual(['D2.1', 'D2.2'])
    for (const h of ['hentikan', 'alihkan', 'gabung']) expect(tampil(h)).toEqual(['D2.1', 'D2.3'])
    expect(dokumenSesuaiHasil(1, 'D1.1', null)).toBe(true)
  })

  it('CR-263: status kepegawaian dari server diutamakan (CPNS dari pangkat.cpns walau teks tanpa "CPNS")', () => {
    expect(statusKepegawaian({ jenis_asn: 'PNS', pangkat_gol: 'Penata Muda (III/a)', status_kepegawaian: 'CPNS' })).toBe('CPNS')
    expect(statusKepegawaian({ jenis_asn: 'PNS', pangkat_gol: 'Penata Muda (CPNS III/a)', status_kepegawaian: 'PNS' })).toBe('PNS')
  })

  it('CR-262: status kepegawaian PNS/CPNS/PPPK', () => {
    expect(statusKepegawaian({ jenis_asn: 'PNS', pangkat_gol: 'Penata (III/c)' })).toBe('PNS')
    expect(statusKepegawaian({ jenis_asn: 'PNS', pangkat_gol: 'Penata Muda (CPNS III/a)' })).toBe('CPNS')
    expect(statusKepegawaian({ jenis_asn: 'PPPK', pangkat_gol: 'IX' })).toBe('PPPK')
  })

  it('bodyRegistrasi mengirim kolom pelapor sesuai jenis saja', () => {
    const dasar = {
      sumber: 1,
      nomor_sumber: ' ',
      tgl_diterima: '2026-01-02',
      nip_pelapor: '1',
      pelapor_nama: 'N',
      pelapor_kontak: 'K',
      asal_bukti: '',
      nip_terlapor: '2',
      uraian: 'u',
    }
    expect(bodyRegistrasi({ ...dasar, pelapor_jenis: 'anonim' })).not.toHaveProperty('nip_pelapor')
    expect(bodyRegistrasi({ ...dasar, pelapor_jenis: 'anonim' })).not.toHaveProperty('pelapor_nama')
    expect(bodyRegistrasi({ ...dasar, pelapor_jenis: 'pegawai' })).toHaveProperty('nip_pelapor', '1')
    expect(bodyRegistrasi({ ...dasar, pelapor_jenis: 'manual' })).toMatchObject({ pelapor_nama: 'N', pelapor_kontak: 'K' })
  })

  it('kodeGalat & kurangDariGalat membaca badan respons', () => {
    const err = galatApi(422, { code: 'tahap_belum_lengkap', errors: { kurang: { isian: ['hasil'], dokumen: ['D2.1'] } } })
    expect(kodeGalat(err)).toBe('tahap_belum_lengkap')
    expect(kurangDariGalat(err)).toEqual({ isian: ['hasil'], dokumen: ['D2.1'] })
    expect(kodeGalat(new Error('x'))).toBeNull()
  })
})

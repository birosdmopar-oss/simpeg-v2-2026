/**
 * MAKE-505 — Detail Kasus: selesaikan + "Lengkapi" + ConfirmDialog (AC-D04.2), 409 `tahap_berubah` memuat ulang dengan pesan
 * (AC-D04.6), tanpa select/date native (AC-D04.5), keputusan K-29 / K-31 / K-32 / K-10, jalur Kode Etik nonaktif, buka kembali.
 */
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('../services/disiplin.service', async (asli) => {
  const mod = await asli<typeof import('../services/disiplin.service')>()
  return {
    ...mod,
    disiplinService: {
      saya: vi.fn(),
      referensi: vi.fn(),
      detail: vi.fn(),
      isian: vi.fn(),
      selesaikan: vi.fn(),
      bukaKembali: vi.fn(),
      pelapor: vi.fn(),
      riwayat: vi.fn(),
      daftar: vi.fn(),
      unggahDokumen: vi.fn(),
      unduhBerkas: vi.fn(),
    },
  }
})

import { disiplinService } from '../services/disiplin.service'
import { muatSaya, resetDisiplin } from '../stores/disiplin'
import type { DetailKasus } from '../types'
import DetailKasusView from '../views/DetailKasusView.vue'

import { detailKasus, itemKasus, referensi, routerUji, verifikasiKosong } from './fixture'
import { galatApi } from './galatApi'

const svc = vi.mocked(disiplinService)
const q = <T extends Element = HTMLElement>(sel: string) => document.body.querySelector<T>(sel)
const qs = (sel: string) => [...document.body.querySelectorAll<HTMLElement>(sel)]
const tombol = (teks: string) => qs('button').find((b) => b.textContent?.trim() === teks)

async function pasang(detail: DetailKasus, peran: ('pic' | 'keuangan')[] = ['pic']) {
  svc.saya.mockResolvedValue({ peran, menu_petugas: true, menu_pegawai: true, menu_pengaturan: false, jumlah_tugas: 0 })
  svc.referensi.mockResolvedValue(referensi)
  svc.detail.mockResolvedValue(detail)
  await muatSaya()
  const router = routerUji()
  await router.push('/disiplin/kasus/7')
  const w = mount(DetailKasusView, { props: { idKasus: 7 }, global: { plugins: [router] }, attachTo: document.body })
  await flushPromises()
  return w
}

async function pilihRadio(wadah: string, nilai: string): Promise<void> {
  const r = q<HTMLInputElement>(`[data-testid="${wadah}"] input[value="${nilai}"]`)!
  r.checked = true
  r.dispatchEvent(new Event('change'))
  await flushPromises()
}

beforeEach(() => {
  resetDisiplin()
  vi.clearAllMocks()
})
afterEach(() => {
  document.body.innerHTML = ''
  resetDisiplin()
})
enableAutoUnmount(afterEach)

describe('AC-D04.2 selesaikan tahap', () => {
  it('kurang tidak kosong → tombol selesaikan nonaktif + daftar "Lengkapi: …"', async () => {
    await pasang(detailKasus({ kurang: { isian: ['hasil', 'benturan'], dokumen: ['D2.1'] } }))
    const btn = q<HTMLButtonElement>('[data-testid="disiplin-selesaikan"]')!
    expect(btn.disabled).toBe(true)
    expect(q('[data-testid="disiplin-lengkapi"]')!.textContent).toBe('Lengkapi: dokumen D2.1, hasil verifikasi, pernyataan benturan kepentingan')
    expect(q('[data-testid="disiplin-dok-D2.1"]')!.textContent).toContain('Wajib')
    expect(q('[data-testid="disiplin-cara-mengisi"]')!.textContent).toContain('Cara mengisi tahap ini')
  })

  it('lengkap → ConfirmDialog; konfirmasi memanggil selesaikan(id, tahap)', async () => {
    const d = detailKasus({ kasus: { tahap: 1 }, verifikasi: null })
    await pasang(d)
    const btn = q<HTMLButtonElement>('[data-testid="disiplin-selesaikan"]')!
    expect(btn.disabled).toBe(false)
    expect(btn.textContent?.trim()).toBe('Registrasi selesai, lanjut ke verifikasi')
    btn.click()
    await flushPromises()
    expect(q('[role="alertdialog"]')!.textContent).toContain('Selesaikan Tahap 1?')
    expect(svc.selesaikan).not.toHaveBeenCalled()

    svc.selesaikan.mockResolvedValue(detailKasus({ kasus: { tahap: 2 } }))
    tombol('Ya, selesaikan')!.click()
    await flushPromises()
    expect(svc.selesaikan).toHaveBeenCalledWith(7, 1)
    expect(q('[data-testid="disiplin-panel-tahap"]')!.textContent).toContain('Tahap 2 · Verifikasi')
  })

  it('422 tahap_belum_lengkap memperbarui daftar Lengkapi dari errors.kurang', async () => {
    await pasang(detailKasus({ kasus: { tahap: 1 }, verifikasi: null }))
    svc.selesaikan.mockRejectedValue(galatApi(422, { code: 'tahap_belum_lengkap', errors: { kurang: { isian: [], dokumen: ['D1.3'] } } }))
    q<HTMLButtonElement>('[data-testid="disiplin-selesaikan"]')!.click()
    await flushPromises()
    tombol('Ya, selesaikan')!.click()
    await flushPromises()
    expect(q('[data-testid="disiplin-lengkapi"]')!.textContent).toBe('Lengkapi: dokumen D1.3')
    expect(q<HTMLButtonElement>('[data-testid="disiplin-selesaikan"]')!.disabled).toBe(true)
  })
})

describe('AC-D04.6 409 tahap_berubah', () => {
  it('selesaikan 409 → kasus dimuat ulang dan pesan konflik tampil', async () => {
    await pasang(detailKasus({ kasus: { tahap: 1 }, verifikasi: null }))
    svc.selesaikan.mockRejectedValue(galatApi(409, { code: 'tahap_berubah', message: 'Tahap kasus sudah berubah.' }))
    svc.detail.mockResolvedValue(detailKasus({ kasus: { tahap: 2 } }))
    q<HTMLButtonElement>('[data-testid="disiplin-selesaikan"]')!.click()
    await flushPromises()
    tombol('Ya, selesaikan')!.click()
    await flushPromises()
    expect(svc.detail).toHaveBeenCalledTimes(2)
    expect(q('[data-testid="disiplin-konflik"]')!.textContent).toContain('Tahap kasus sudah berubah')
    expect(q('[data-testid="disiplin-panel-tahap"]')!.textContent).toContain('Tahap 2 · Verifikasi')
  })

  it('PATCH isian 409 → dimuat ulang dengan pesan', async () => {
    await pasang(detailKasus())
    svc.isian.mockRejectedValue(galatApi(409, { code: 'tahap_berubah' }))
    await pilihRadio('disiplin-v-hasil', 'lanjut')
    expect(svc.isian).toHaveBeenCalledWith(7, 2, expect.objectContaining({ hasil: 'lanjut' }))
    expect(svc.detail).toHaveBeenCalledTimes(2)
    expect(q('[data-testid="disiplin-konflik"]')).not.toBeNull()
  })
})

describe('AC-D04.5 komponen shared/ui', () => {
  it('tanpa <select> atau <input type=date> native di detail', async () => {
    await pasang(detailKasus({ verifikasi: verifikasiKosong({ hasil: 'alihkan', benturan: 'ada' }) }))
    // Native hanya boleh sebagai pembawa nilai tersembunyi (sr-only) di dalam komponen shared/ui.
    expect(qs('select').length).toBeGreaterThan(0)
    expect(qs('select').every((e) => e.classList.contains('sr-only') && e.getAttribute('aria-hidden') === 'true')).toBe(true)
    expect(qs('input[type="date"]')).toHaveLength(0)
    expect(qs('[title]').filter((e) => e.tagName !== 'svg')).toHaveLength(0)
  })
})

describe('Isian verifikasi (keputusan K-29 / K-31 / K-32, Kode Etik)', () => {
  it('K-29: pernyataan benturan tanpa nilai bawaan', async () => {
    await pasang(detailKasus())
    const radio = qs('[data-testid="disiplin-v-benturan"] input[type="radio"]') as HTMLInputElement[]
    expect(radio).toHaveLength(2)
    expect(radio.some((r) => r.checked)).toBe(false)
  })

  it('K-32: hasil gabung mengirim kode alasan G01 otomatis tanpa pilihan kode', async () => {
    await pasang(detailKasus())
    svc.isian.mockResolvedValue(detailKasus({ verifikasi: verifikasiKosong({ hasil: 'gabung', kode_alasan: 'G01' }) }))
    svc.daftar.mockResolvedValue({ items: [itemKasus(3)], total: 1, page: 1, per_page: 100 })
    await pilihRadio('disiplin-v-hasil', 'gabung')
    expect(svc.isian).toHaveBeenCalledWith(7, 2, expect.objectContaining({ hasil: 'gabung', kode_alasan: 'G01' }))
    expect(q('[data-testid="disiplin-v-kode-gabung"]')!.textContent).toContain('G01')
    expect(q('[data-testid="disiplin-v-kode-alasan"]')).toBeNull()
    expect(svc.daftar).toHaveBeenCalledWith({ saring: 'aktif', per_page: 100 })
  })

  it('K-31: penanda itikad buruk hanya untuk hasil hentikan dengan pelapor bukan anonim', async () => {
    let w = await pasang(detailKasus({ verifikasi: verifikasiKosong({ hasil: 'hentikan' }) }))
    expect(q('[data-testid="disiplin-v-itikad"]')).not.toBeNull()
    w.unmount()
    w = await pasang(detailKasus({ kasus: { pelapor_jenis: 'anonim' }, verifikasi: verifikasiKosong({ hasil: 'hentikan' }) }))
    expect(q('[data-testid="disiplin-v-itikad"]')).toBeNull()
    w.unmount()
    await pasang(detailKasus({ verifikasi: verifikasiKosong({ hasil: 'lanjut' }) }))
    expect(q('[data-testid="disiplin-v-itikad"]')).toBeNull()
  })

  it('jalur Kode Etik tampil nonaktif dengan alasan "Menunggu arahan pimpinan"', async () => {
    await pasang(detailKasus())
    const ke = q<HTMLInputElement>('[data-testid="disiplin-v-jalur"] input[value="kode_etik"]')!
    expect(ke.disabled).toBe(true)
    expect(document.getElementById(ke.getAttribute('aria-describedby')!)!.textContent).toBe('Menunggu arahan pimpinan')
    expect(q('[data-testid="disiplin-v-jalur"] [data-ui="radio-alasan"]')!.getAttribute('data-tooltip')).toBe('Menunggu arahan pimpinan')
  })

  it('hasil alihkan mengisi kewenangan "instansi" sekaligus', async () => {
    await pasang(detailKasus())
    svc.isian.mockResolvedValue(detailKasus())
    await pilihRadio('disiplin-v-hasil', 'alihkan')
    expect(svc.isian).toHaveBeenCalledWith(7, 2, expect.objectContaining({ hasil: 'alihkan', kewenangan: 'instansi', kode_alasan: null }))
  })
})

describe('K-10 identitas pelapor', () => {
  it('identitas pelapor hanya dimuat lewat aksi "Lihat identitas pelapor"', async () => {
    await pasang(detailKasus())
    tombol('Pihak')!.click()
    await flushPromises()
    expect(svc.pelapor).not.toHaveBeenCalled()
    expect(q('[data-testid="disiplin-pelapor"]')).toBeNull()
    svc.pelapor.mockResolvedValue({ jenis: 'pegawai', nip: '198001012010011001', nama: 'Pelapor Contoh', kontak: null })
    q<HTMLButtonElement>('[data-testid="disiplin-lihat-pelapor"]')!.click()
    await flushPromises()
    expect(svc.pelapor).toHaveBeenCalledWith(7)
    expect(q('[data-testid="disiplin-pelapor"]')!.textContent).toContain('Pelapor Contoh')
  })

  it('pelapor anonim: tanpa aksi lihat identitas', async () => {
    await pasang(detailKasus({ kasus: { pelapor_jenis: 'anonim' } }))
    tombol('Pihak')!.click()
    await flushPromises()
    expect(q('[data-testid="disiplin-lihat-pelapor"]')).toBeNull()
  })
})

describe('Kasus tidak dilanjutkan', () => {
  it('menampilkan nomor arsip; buka kembali wajib alasan lalu ConfirmDialog', async () => {
    await pasang(
      detailKasus({
        kasus: { keadaan: 'tidak_dilanjutkan', nomor_arsip: 'ARS-DIS-2026-0001' },
        verifikasi: verifikasiKosong({ hasil: 'hentikan', kode_alasan: 'H01' }),
      }),
    )
    expect(q('[data-testid="disiplin-panel-tahap"]')).toBeNull()
    expect(q('[data-testid="disiplin-nomor-arsip"]')!.textContent).toBe('ARS-DIS-2026-0001')
    expect(q('[data-testid="disiplin-tidak-lanjut"]')!.textContent).toContain('H01 — Tidak cukup bukti')

    q<HTMLButtonElement>('[data-testid="disiplin-buka-kembali"]')!.click()
    await flushPromises()
    expect(q('[data-testid="disiplin-tidak-lanjut"]')!.textContent).toContain('Alasan membuka kembali wajib diisi.')
    expect(q('[role="alertdialog"]')).toBeNull()

    const ta = q<HTMLTextAreaElement>('[data-testid="disiplin-buka-alasan"]')!
    ta.value = 'Bukti baru dari atasan'
    ta.dispatchEvent(new Event('input'))
    await flushPromises()
    q<HTMLButtonElement>('[data-testid="disiplin-buka-kembali"]')!.click()
    await flushPromises()
    svc.bukaKembali.mockResolvedValue(detailKasus())
    tombol('Ya, buka kembali')!.click()
    await flushPromises()
    expect(svc.bukaKembali).toHaveBeenCalledWith(7, 'Bukti baru dari atasan')
    expect(q('[data-testid="disiplin-panel-tahap"]')).not.toBeNull()
  })
})

describe('Biro Keuangan', () => {
  it('DTO terbatas: tanpa panel tahap, tab Riwayat, maupun aksi identitas pelapor', async () => {
    const d = detailKasus({ kasus: { tahap: 6 } })
    await pasang({ kasus: d.kasus, dokumen: [] }, ['keuangan'])
    expect(q('[data-testid="disiplin-panel-tahap"]')).toBeNull()
    expect(tombol('Riwayat')).toBeUndefined()
    expect(q('[data-testid="disiplin-kartu"]')).not.toBeNull()
  })
})

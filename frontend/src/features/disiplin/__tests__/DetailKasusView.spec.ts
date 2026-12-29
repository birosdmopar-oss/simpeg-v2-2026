/**
 * MAKE-505 — Detail Kasus: selesaikan + "Lengkapi" + ConfirmDialog (AC-D04.2), 409 `tahap_berubah` memuat ulang dengan pesan
 * (AC-D04.6), tanpa select/date native (AC-D04.5), keputusan K-29 / K-31 / K-32 / K-10, jalur Kode Etik nonaktif, buka kembali.
 * CR-260: ubah isian Tahap 1 lewat ConfirmDialog, terkunci sesudah Tahap 1 (K-36); urutan kasus induk (K-37).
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
      cariPegawai: vi.fn(),
    },
  }
})

import { disiplinService } from '../services/disiplin.service'
import { muatSaya, resetDisiplin } from '../stores/disiplin'
import type { DetailKasus } from '../types'
import DetailKasusView from '../views/DetailKasusView.vue'

import { detailKasus, itemKasus, referensi, routerUji, verifikasiKosong, STUB_KERANGKA } from './fixture'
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
  const w = mount(DetailKasusView, { props: { idKasus: 7 }, global: { plugins: [router], stubs: STUB_KERANGKA }, attachTo: document.body })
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
    expect(svc.selesaikan).toHaveBeenCalledWith(7, 1, {})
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
    expect(q('[data-testid="disiplin-v-itikad-anonim"]')).toBeNull()
    w.unmount()
    w = await pasang(detailKasus({ kasus: { pelapor_jenis: 'anonim' }, verifikasi: verifikasiKosong({ hasil: 'hentikan' }) }))
    expect(q('[data-testid="disiplin-v-itikad"]')).toBeNull()
    // CR-269 (v31 `itkFields`): catatan pengganti untuk pelapor anonim.
    expect(q('[data-testid="disiplin-v-itikad-anonim"]')!.textContent?.trim()).toBe('Pelapor anonim: penilaian itikad buruk tidak dapat dicatat.')
    w.unmount()
    await pasang(detailKasus({ kasus: { pelapor_jenis: 'anonim' }, verifikasi: verifikasiKosong({ hasil: 'lanjut' }) }))
    expect(q('[data-testid="disiplin-v-itikad"]')).toBeNull()
    expect(q('[data-testid="disiplin-v-itikad-anonim"]')).toBeNull()
  })

  it('K-46: opsi "Di luar Tabel 1 (lainnya)" tanpa nomor; uraian tidak tampil untuk pola 1..13', async () => {
    await pasang(detailKasus({ verifikasi: verifikasiKosong({ hasil: 'lanjut', pola_perkiraan: 1 }) }))
    expect(q('[data-testid="disiplin-v-pola-uraian"]')).toBeNull()
    expect([...document.querySelectorAll('[data-testid="disiplin-v-pola"] select option')].map((o) => o.textContent?.trim())).toContain(
      'Di luar Tabel 1 (lainnya)',
    )
  })

  it('K-46: uraian pola lainnya wajib dengan penghitung; galat 422 tampil di kolomnya', async () => {
    await pasang(detailKasus({ verifikasi: verifikasiKosong({ hasil: 'lanjut', pola_perkiraan: 0 }) }))
    const uraian = q<HTMLTextAreaElement>('[data-testid="disiplin-v-pola-uraian"]')!
    expect(uraian.getAttribute('aria-required')).toBe('true')
    expect(document.body.textContent).toContain('0/200')
    expect(document.body.textContent).toContain('Tabel 1 hanya alat bantu identifikasi awal')

    svc.isian.mockRejectedValueOnce(
      galatApi(422, { message: 'Isian tidak valid.', errors: { pola_lainnya_uraian: ['Uraian perbuatan maksimal 200 karakter.'] } }),
    )
    uraian.value = 'Memakai kendaraan dinas untuk keperluan pribadi (uji).'
    uraian.dispatchEvent(new Event('input'))
    uraian.dispatchEvent(new Event('blur'))
    await flushPromises()
    expect(svc.isian).toHaveBeenCalledWith(7, 2, { pola_lainnya_uraian: 'Memakai kendaraan dinas untuk keperluan pribadi (uji).' })
    expect(q('[data-testid="disiplin-v-pola-uraian-error"]')!.textContent).toContain('Uraian perbuatan maksimal 200 karakter.')
  })

  it('K-43: "Bukti dan dasar penilaian" itikad buruk wajib di Tahap 2; galat 422 tampil di kolomnya', async () => {
    await pasang(detailKasus({ kasus: { itikad_buruk: true }, verifikasi: verifikasiKosong({ hasil: 'hentikan' }) }))
    const panel = q('[data-testid="disiplin-v-itikad"]')!
    expect(panel.textContent).toContain('Bukti dan dasar penilaian')
    const catatan = panel.querySelector<HTMLTextAreaElement>('textarea')!
    expect(catatan.getAttribute('aria-required')).toBe('true')
    expect(panel.textContent).toContain('SK Sesmen 116/2026 Lampiran huruf C angka 4 huruf d dan f')

    svc.isian.mockRejectedValueOnce(
      galatApi(422, { message: 'Isian tidak valid.', errors: { itikad_buruk_catatan: ['Catatan itikad buruk maksimal 500 karakter.'] } }),
    )
    catatan.value = 'Bukti laporan direkayasa (uji).'
    catatan.dispatchEvent(new Event('input'))
    catatan.dispatchEvent(new Event('blur'))
    await flushPromises()
    expect(svc.isian).toHaveBeenCalledWith(7, 2, { itikad_buruk_catatan: 'Bukti laporan direkayasa (uji).' })
    expect(q('[data-testid="disiplin-v-itikad"]')!.textContent).toContain('Catatan itikad buruk maksimal 500 karakter.')
  })

  it('jalur Kode Etik tampil nonaktif dengan alasan "Menunggu arahan pimpinan"', async () => {
    await pasang(detailKasus())
    const ke = q<HTMLInputElement>('[data-testid="disiplin-v-jalur"] input[value="kode_etik"]')!
    expect(ke.disabled).toBe(true)
    expect(document.getElementById(ke.getAttribute('aria-describedby')!)!.textContent).toBe('Menunggu arahan pimpinan')
    expect(q('[data-testid="disiplin-v-jalur"] [data-ui="radio-alasan"]')!.getAttribute('data-tooltip')).toBe('Menunggu arahan pimpinan')
  })

  it('CR-262: catatan dasar hukum Jalur, Kewenangan, Benturan; catatan Gabung pada Kasus induk', async () => {
    await pasang(detailKasus({ verifikasi: verifikasiKosong({ hasil: 'gabung', kode_alasan: 'G01' }) }))
    const isi = q('[data-testid="disiplin-isian-verifikasi"]')!.textContent!
    expect(isi).toContain('SK Sesmen 116/2026 Lampiran huruf C angka 3 huruf c')
    expect(isi).toContain('PNS: PP 94/2021 Ps 27–29 · PPPK: Permenparekraf 10/2024 Ps 24 (tata cara mengikuti ketentuan PNS)')
    expect(q('[data-testid="disiplin-v-benturan-acuan"]')!.textContent).toBe(
      'Acuan: SK Sesmen 116/2026 Lampiran huruf C angka 3 huruf b dan e, serta huruf A angka 2 huruf c.',
    )
    expect(isi).toContain('Bukti dan pelapor akan ditautkan ke kasus induk.')
  })

  it('CR-262: dokumen Tahap 2 mengikuti hasil (belum: D2.1; lanjut: D2.1, D2.2; selain lanjut: D2.1, D2.3)', async () => {
    const kode = () => qs('[data-testid="disiplin-dok-tahap"] > li').map((e) => e.dataset.testid?.replace('disiplin-dok-', ''))
    let w = await pasang(detailKasus())
    expect(kode()).toEqual(['D2.1'])
    w.unmount()
    // Baris D2.3 belum diunggah (aktif null) tetap disembunyikan untuk hasil lanjut.
    const lanjut = detailKasus({ verifikasi: verifikasiKosong({ hasil: 'lanjut' }) })
    lanjut.dokumen = [{ kode: 'D2.3', nama: 'Surat penghentian/pengalihan/penggabungan', aktif: null, versi: [] }]
    w = await pasang(lanjut)
    expect(kode()).toEqual(['D2.1', 'D2.2'])
    w.unmount()
    await pasang(detailKasus({ verifikasi: verifikasiKosong({ hasil: 'hentikan' }) }))
    expect(kode()).toEqual(['D2.1', 'D2.3'])
  })

  it('CR-262: kartu ringkas memuat status kepegawaian, pangkat/golongan, atasan langsung, dan tenggat + sisa HK', async () => {
    await pasang(detailKasus())
    const kartu = q('[data-testid="disiplin-kartu"]')!.textContent!
    for (const t of ['Status kepegawaian', 'Pangkat/golongan', 'Atasan langsung', '20 Des 2026 · sisa 5 HK']) expect(kartu).toContain(t)
    expect(q('[data-testid="disiplin-panel-tahap"]')!.textContent).toContain('Tenggat: 20 Des 2026 · sisa 5 HK')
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
  it('AC-D08.4: tampilan hanya baca tanpa panel tahap, tab Pihak/Riwayat, maupun aksi identitas pelapor', async () => {
    const d = detailKasus({ kasus: { tahap: 6 } })
    await pasang({ kasus: d.kasus, dokumen: [] }, ['keuangan'])
    expect(q('[data-testid="disiplin-panel-tahap"]')).toBeNull()
    expect(tombol('Riwayat')).toBeUndefined()
    expect(tombol('Pihak')).toBeUndefined()
    expect(q('[data-testid="disiplin-tampilan-keuangan"]')).not.toBeNull()
    expect(q('[data-testid="disiplin-keu-terkunci-pihak"]')!.textContent).toContain('tidak tersedia untuk peran Anda')
    expect(qs('[data-testid^="disiplin-keu-dok-"]').map((e) => e.dataset.testid)).toEqual(['disiplin-keu-dok-D5.1', 'disiplin-keu-dok-D8.1', 'disiplin-keu-dok-D8.2'])
  })

  it('CR-270: jenis hukuman (persen tunkin, masa), tanggal efektif, dan periode potongan dari `keputusan` DTO Biro Keuangan', async () => {
    const d = detailKasus({ kasus: { tahap: 8 } })
    await pasang(
      {
        kasus: d.kasus,
        dokumen: [],
        keputusan: {
          nomor: 'KEP-07/BUC/XII/2026',
          tanggal: '2026-12-11',
          hukuman: { nama: 'Pemotongan tunjangan kinerja 25% selama 6 bulan', persen_tunkin: 25, masa_bulan: 6 },
          dampak_keuangan: 'Tunjangan kinerja dipotong 25% selama 6 bulan',
          tgl_efektif: '2027-01-06',
          tgl_akhir: '2027-07-05',
          periode_potongan: { seharusnya: '2027-01', realisasi: '2027-02' },
        },
      },
      ['keuangan'],
    )
    expect(q('[data-testid="disiplin-keu-jenis"]')!.textContent).toBe('Pemotongan tunjangan kinerja 25% selama 6 bulan · potongan tunkin 25% · 6 bulan')
    expect(q('[data-testid="disiplin-keu-efektif"]')!.textContent?.replace(/\s+/g, ' ').trim()).toBe('6 Jan 2027 s.d. 5 Jul 2027')
    expect(q('[data-testid="disiplin-keu-periode-seharusnya"]')!.textContent).toBe('Januari 2027')
    expect(q('[data-testid="disiplin-keu-periode-realisasi"]')!.textContent).toBe('Februari 2027')
    expect(q('[data-testid="disiplin-keu-keputusan"]')!.textContent).toContain('KEP-07/BUC/XII/2026')
  })
})

describe('CR-260', () => {
  const tahap1 = () => detailKasus({ kasus: { tahap: 1, sumber: 1, nomor_sumber: 'ND-1', asal_bukti: null }, verifikasi: null, kurang: { isian: [], dokumen: ['D1.2'] } })

  it('K-36: isian Tahap 1 dapat diubah; simpan lewat ConfirmDialog mengirim kolom yang berubah saja', async () => {
    await pasang(tahap1())
    expect(q('[data-testid="disiplin-t1-ringkasan"]')!.textContent).toContain('Uraian contoh')
    q<HTMLButtonElement>('[data-testid="disiplin-t1-ubah"]')!.click()
    await flushPromises()
    expect(q('[data-testid="disiplin-reg-terlapor-kartu"]')!.textContent).toContain('Pegawai Contoh')
    expect(q('[data-testid="disiplin-reg-pelapor-tersimpan"]')!.textContent).toContain('dirahasiakan')
    expect(q<HTMLButtonElement>('[data-testid="disiplin-t1-simpan"]')!.disabled).toBe(true)

    const uraian = q<HTMLTextAreaElement>('[data-testid="disiplin-reg-uraian"]')!
    uraian.value = 'Uraian diperbaiki'
    uraian.dispatchEvent(new Event('input'))
    await flushPromises()
    q<HTMLButtonElement>('[data-testid="disiplin-t1-simpan"]')!.click()
    await flushPromises()
    expect(svc.isian).not.toHaveBeenCalled()
    expect(q('[role="alertdialog"], [role="dialog"]')!.textContent).toContain('Simpan perubahan isian registrasi?')

    svc.isian.mockResolvedValueOnce(detailKasus({ kasus: { tahap: 1, uraian: 'Uraian diperbaiki' }, verifikasi: null }))
    tombol('Ya, simpan')!.click()
    await flushPromises()
    expect(svc.isian).toHaveBeenCalledWith(7, 1, { uraian: 'Uraian diperbaiki' })
    expect(q('[data-testid="disiplin-t1-form"]')).toBeNull()
    expect(q('[data-testid="disiplin-t1-ringkasan"]')!.textContent).toContain('Uraian diperbaiki')
  })

  it('K-36: 422 per kolom tetap di form; ganti pelapor mengirim kolom pelapor', async () => {
    await pasang(tahap1())
    q<HTMLButtonElement>('[data-testid="disiplin-t1-ubah"]')!.click()
    await flushPromises()
    q<HTMLButtonElement>('[data-testid="disiplin-reg-ganti-pelapor"]')!.click()
    await flushPromises()
    await pilihRadio('disiplin-form-registrasi', 'manual')
    const nama = q<HTMLInputElement>('[data-testid="disiplin-reg-nama-pelapor"] input, input[data-testid="disiplin-reg-nama-pelapor"]')!
    nama.value = 'Pelapor Contoh'
    nama.dispatchEvent(new Event('input'))
    await flushPromises()

    svc.isian.mockRejectedValueOnce(galatApi(422, { message: 'Isian tidak valid.', errors: { pelapor_nama: ['Nama pelapor maksimal 150 karakter.'] } }))
    q<HTMLButtonElement>('[data-testid="disiplin-t1-simpan"]')!.click()
    await flushPromises()
    tombol('Ya, simpan')!.click()
    await flushPromises()
    expect(svc.isian).toHaveBeenCalledWith(7, 1, { pelapor_jenis: 'manual', nip_pelapor: null, pelapor_nama: 'Pelapor Contoh', pelapor_kontak: '' })
    expect(q('[data-testid="disiplin-t1-form"]')!.textContent).toContain('Nama pelapor maksimal 150 karakter.')
  })

  it('K-36: sesudah Tahap 1 selesai isian registrasi terkunci (tanpa aksi ubah)', async () => {
    await pasang(detailKasus())
    expect(q('[data-testid="disiplin-isian-tahap1"]')).toBeNull()
    expect(q('[data-testid="disiplin-t1-ubah"]')).toBeNull()
  })

  it('K-37: kasus induk — terlapor sama di atas, format "nomor · nama terlapor", tanpa kasus ini', async () => {
    const lain = { ...itemKasus(3).terlapor, nip: '198001012005011001', nama: 'Orang Lain' }
    svc.daftar.mockResolvedValue({
      items: [itemKasus(3, { terlapor: lain }), itemKasus(4), itemKasus(7), itemKasus(5, { terlapor: lain })],
      total: 4,
      page: 1,
      per_page: 100,
    })
    await pasang(detailKasus({ verifikasi: verifikasiKosong({ hasil: 'gabung', kode_alasan: 'G01' }) }))
    const label = qs('[data-testid="disiplin-v-induk"] option, select[aria-label="Kasus induk"] option')
      .map((o) => o.textContent?.trim())
      .filter((t) => t && t.startsWith('DT-'))
    expect(label).toEqual(['DT-2026-0004 · Pegawai Contoh, S.T.', 'DT-2026-0003 · Orang Lain', 'DT-2026-0005 · Orang Lain'])
  })
})


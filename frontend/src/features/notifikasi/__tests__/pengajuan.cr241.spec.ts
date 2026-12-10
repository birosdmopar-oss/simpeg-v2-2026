/**
 * Dampak BE CR-241 pada FE CR-242 (History/Detail Pengajuan): penanda berkas {ada, format}, teks tampil aditif, approver null.
 */
import { describe, expect, it } from 'vitest'

import { teksNilai, teksPenandaBerkas } from '../pengajuan'
import { normalisasiPengajuan } from '../services/notifikasi.service'

describe('teksPenandaBerkas / teksNilai', () => {
  it('penanda {ada, format} → teks; bukan penanda → null', () => {
    expect(teksPenandaBerkas({ ada: true, format: 'pdf' })).toBe('Ada berkas (PDF)')
    expect(teksPenandaBerkas({ ada: true, format: null })).toBe('Ada berkas')
    expect(teksPenandaBerkas({ ada: false, format: null })).toBe('Tidak ada berkas')
    expect(teksPenandaBerkas('x')).toBeNull()
    expect(teksPenandaBerkas([1])).toBeNull()
    expect(teksPenandaBerkas(null)).toBeNull()
  })

  it('teksNilai: penanda → teks, objek lain → null (bukan "[object Object]"), skalar tetap', () => {
    expect(teksNilai({ ada: true, format: 'jpg' })).toBe('Ada berkas (JPG)')
    expect(teksNilai({ aneh: 1 })).toBeNull()
    expect(teksNilai(5)).toBe('5')
    expect(teksNilai('')).toBeNull()
  })

  it('normalisasiPengajuan tetap tahan data tanpa kunci aditif', () => {
    expect(normalisasiPengajuan({ id: 'a:1', status: 1 }).status).toBe(1)
  })
})

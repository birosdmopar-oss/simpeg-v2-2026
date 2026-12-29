import { describe, expect, it } from 'vitest'

import { rentangTanggalRingkas } from '../rentangTanggal'

describe('rentangTanggalRingkas (CR-248 D-5)', () => {
  it.each([
    ['2026-12-14', '2026-12-18', 'pendek', '14–18 Des 2026'],
    ['2026-12-14', '2026-12-18', 'panjang', '14–18 Desember 2026'],
    ['2026-12-14', '2026-12-14', 'pendek', '14 Des 2026'],
    ['2026-11-28', '2026-12-02', 'pendek', '28 Nov – 2 Des 2026'],
    ['2026-12-30', '2027-01-02', 'pendek', '30 Des 2026 – 2 Jan 2027'],
    ['2026-08-05', '2026-08-07', 'pendek', '5–7 Agu 2026'],
    ['2026-12-31 08:00:00', '2027-01-01', 'panjang', '31 Desember 2026 – 1 Januari 2027'],
  ] as const)('%s s.d. %s (%s) → %s', (a, z, b, hasil) => {
    expect(rentangTanggalRingkas(a, z, b)).toBe(hasil)
  })

  it('tanggal tak terbaca dikembalikan apa adanya; kosong → "—"', () => {
    expect(rentangTanggalRingkas('kemarin', '2026-01-01')).toBe('kemarin')
    expect(rentangTanggalRingkas('', '')).toBe('—')
    expect(rentangTanggalRingkas('2026-01-05', '')).toBe('5 Jan 2026')
  })
})

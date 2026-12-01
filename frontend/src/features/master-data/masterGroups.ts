/**
 * CR-198 (K2, U5): pengelompokan menu kiri Master Data per grup dengan label grup Figma (G-02..G-07, Kelola FAQ).
 * Peta statis di FE karena GET /master/meta tidak mengirim grup. Master yang tidak ada di peta (termasuk master baru)
 * masuk grup "Lainnya". Rute `/master/:entity` dan label master tetap dari meta backend.
 *
 * Test pembanding (U5) membaca kunci entity dari backend/app/Config/MasterData.php: peta tidak boleh menyebut entity
 * yang tidak ada, dan setiap entity yang tidak dipetakan harus tercantum di MASTER_LAINNYA (keputusan sadar).
 */
import type { MasterMeta } from './types'

export interface MasterGrup {
  key: string
  label: string
  entities: readonly string[]
}

export const MASTER_GRUP: readonly MasterGrup[] = [
  {
    key: 'jabatan-organisasi',
    label: 'Jabatan, Unit & Satker',
    entities: [
      'unit',
      'satker',
      'group-jabatan',
      'sub-group-jabatan',
      'kelas-jabatan',
      'jabatan',
      'rumpun-jabatan',
      'subrumpun-jabatan',
      'jabatan-akademik',
      'periode-struktur-jabatan',
    ],
  },
  { key: 'lokasi-presensi', label: 'Lokasi Presensi', entities: ['lokasi-presensi', 'aturan-lokasi-presensi'] },
  { key: 'kenaikan-pangkat', label: 'Kenaikan Pangkat', entities: ['pangkat', 'jenis-kp', 'gol-pppk'] },
  { key: 'pendidikan', label: 'Pendidikan', entities: ['jenjang-pendidikan', 'bidang-pendidikan', 'jurusan-pendidikan'] },
  {
    key: 'diklat-hukdis',
    label: 'Diklat, Hukdis, Konket & Tanda Jasa',
    entities: ['diklat', 'tingkat-hukdis', 'jenis-hukdis', 'jenis-konket', 'tanda-jasa'],
  },
  {
    key: 'data-umum-wilayah',
    label: 'Data Umum & Wilayah',
    entities: ['agama', 'jenis-pegawai', 'jenis-status', 'kantor', 'provinsi', 'kabupaten-kota', 'kecamatan', 'kelurahan'],
  },
  { key: 'faq', label: 'Kelola FAQ', entities: ['faq-topic', 'faq-sub-topic', 'faq-article'] },
]

export const GRUP_LAINNYA = { key: 'lainnya', label: 'Lainnya' } as const

/** Entity yang SENGAJA tidak dipetakan (masuk "Lainnya"). Master baru di backend wajib ditambahkan ke peta atau ke sini. */
export const MASTER_LAINNYA: readonly string[] = ['bidang-kursem', 'instansi-kursem', 'jenis-libur']

export interface MasterGrupTampil {
  key: string
  label: string
  items: MasterMeta[]
}

/**
 * Kelompokkan meta: urutan grup mengikuti MASTER_GRUP lalu "Lainnya"; urutan master di dalam grup mengikuti urutan
 * meta backend. Grup tanpa master tidak ditampilkan. Entity di meta yang tidak dipetakan selalu masuk "Lainnya".
 */
export function kelompokkanMaster(metas: readonly MasterMeta[]): MasterGrupTampil[] {
  const grupOf = new Map<string, string>()
  for (const g of MASTER_GRUP) for (const e of g.entities) grupOf.set(e, g.key)
  const hasil: MasterGrupTampil[] = [
    ...MASTER_GRUP.map((g) => ({ key: g.key, label: g.label, items: [] as MasterMeta[] })),
    { key: GRUP_LAINNYA.key, label: GRUP_LAINNYA.label, items: [] as MasterMeta[] },
  ]
  for (const m of metas) {
    const key = grupOf.get(m.key) ?? GRUP_LAINNYA.key
    hasil.find((g) => g.key === key)!.items.push(m)
  }
  return hasil.filter((g) => g.items.length > 0)
}

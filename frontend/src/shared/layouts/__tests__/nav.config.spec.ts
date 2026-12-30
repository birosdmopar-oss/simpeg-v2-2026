/**
 * nav.config — menu sidebar redesign per role & fase aktif. Hak akses mengikuti Matriks Role x Endpoint
 * (Fase 3: Matriks v2 + keputusan user). Semua menu yang ada di `main` (termasuk Web Config) wajib ada; menu Fase 3
 * tampil sejak B-20 penutup (WS-2 MAKE-014), menu Layanan Fase 4 sejak penutup M7 (MAKE-026, PRD Fase 4 §6.11.2), dan
 * menu Presensi Fase 5 sejak penutup 5C (MAKE-053, tanpa `rilis`; anak per role `NavChild.roles`), dan menu Fase 6–8
 * (Integrasi, Pusat Notifikasi, Arsip, Laporan, Dokumen, konten admin, Halo Simpeg, Chatbot Manager) sejak rilis menu Fase 8
 * (ACTIVE_PHASE = 8, CR-135). Item tanpa `to` dan tanpa anak (E-Kinerja/E-Talenta, belum ada halaman) tidak pernah tampil [V2].
 */
import { describe, expect, it } from 'vitest'

import { Role, type RoleCode } from '@/features/auth/types'

import { ACTIVE_PHASE, buildNav } from '../nav.config'

const labels = (role: Parameters<typeof buildNav>[0], phase?: number): string[] =>
  buildNav(role, phase).flatMap((g) => g.items.map((i) => i.label))

const rolesWith = (menu: string, phase?: number): RoleCode[] => Object.values(Role).filter((r) => labels(r, phase).includes(menu))

// CR-302: Plt/Plh pindah ke Pengaturan → Petugas; Verifikasi LKH disembunyikan dari sidebar.
const FASE3_MENUS = ['Daftar Pegawai', 'Struktur Organisasi', 'Konfirmasi Ketidakhadiran', 'Usulan Karpeg/Karis']

describe('buildNav — fase aktif 8 (rilis menu Fase 8, CR-135)', () => {
  it('ACTIVE_PHASE = 8 sejak sign-off Fase 8 (Horii 18-11-2026, H8-11 (a))', () => {
    expect(ACTIVE_PHASE).toBe(8)
  })

  // Menu lengkap per role (urut sidebar). Role 1: "Halo Simpeg" dua kali = master admin (Pengaturan) + halaman tiket (Pusat Bantuan).
  const BERITA = ['Portal Berita', 'Kamus Kepegawaian']
  // MAKE-509: menu pegawai Disiplin (role 2/6/7); shell menyaringnya dengan `saya.menu_pegawai` (`saringMenuDisiplin`).
  const DISIPLIN_PEGAWAI = ['Beranda Disiplin', 'Keputusan Saya', 'Koreksi Data']
  // MAKE-511: + Dashboard Disiplin (G/P/K, role 2/6/7); petugas role 2: + Kasus Berdampak Keuangan, Validasi, Laporan Semester;
  // Super Admin: Pengaturan + Jejak Audit (shell menyaring dengan `saya.menu_pengaturan`).
  const DISIPLIN_PETUGAS_BARU = ['Kasus Berdampak Keuangan', 'Validasi Promosi/Mutasi']
  it.each([
    [
      Role.SUPER_ADMIN,
      ['Beranda', 'Notifikasi', ...FASE3_MENUS, 'Arsip', 'Layanan', 'Presensi', 'Laporan', 'Dokumen', 'Pengaturan', 'Jejak Audit', ...BERITA, 'Kelola Berita', 'Kelola Konten', 'Form Digital', 'Survei Layanan',
        'Master Data', 'Angka Kredit JF', 'Konfigurasi Web', 'Hari Libur', 'Manajemen Akun', 'Petugas', 'Integrasi', 'Chatbot Manager', 'Halo Simpeg', 'Halo Simpeg', 'FAQ'],
    ],
    // MAKE-505: grup Disiplin Terintegrasi ada di buildNav role 2; shell menyaringnya per peran petugas (`saringMenuDisiplin`).
    // MAKE-509: + menu pegawai (Beranda Disiplin, Keputusan Saya, Koreksi Data) untuk role 2/6/7.
    [
      Role.PEGAWAI,
      ['Beranda', 'Notifikasi', 'Arsip', 'Struktur Organisasi', 'Konfirmasi Ketidakhadiran', 'Usulan Karpeg/Karis', 'Layanan', 'Presensi',
        'Tugas Saya', 'Daftar Kasus', 'Registrasi Temuan', ...DISIPLIN_PEGAWAI, ...DISIPLIN_PETUGAS_BARU, 'Dashboard Disiplin', 'Laporan Semester', ...BERITA, 'Halo Simpeg', 'FAQ'],
    ],
    [
      Role.ADMIN_SATKER,
      ['Beranda', 'Notifikasi', 'Daftar Pegawai', 'Struktur Organisasi', 'Konfirmasi Ketidakhadiran', 'Arsip', 'Layanan', 'Presensi', 'Laporan', 'Dokumen',
        ...BERITA, 'Kelola Berita', 'Manajemen Akun', 'Petugas', 'Halo Simpeg', 'FAQ'],
    ],
    [
      Role.ADMIN_VIEW_ESELON1,
      ['Beranda', 'Daftar Pegawai', 'Struktur Organisasi', 'Konfirmasi Ketidakhadiran', 'Usulan Karpeg/Karis', 'Arsip', 'Layanan', 'Presensi', 'Laporan', 'Dokumen', ...BERITA, 'Hari Libur', 'Petugas', 'Halo Simpeg', 'FAQ'],
    ],
    [
      Role.MENTERI,
      ['Beranda', 'Daftar Pegawai', 'Struktur Organisasi', 'Konfirmasi Ketidakhadiran', 'Usulan Karpeg/Karis', 'Arsip', 'Layanan', 'Presensi', 'Laporan', 'Dokumen', ...BERITA, 'Hari Libur', 'Petugas', 'Halo Simpeg', 'FAQ'],
    ],
    [Role.PTT, ['Beranda', 'Notifikasi', 'Arsip', 'Struktur Organisasi', 'Konfirmasi Ketidakhadiran', 'Layanan', 'Presensi', ...DISIPLIN_PEGAWAI, 'Dashboard Disiplin', ...BERITA, 'Halo Simpeg', 'FAQ']],
    [
      Role.PPPK,
      ['Beranda', 'Notifikasi', 'Arsip', 'Struktur Organisasi', 'Konfirmasi Ketidakhadiran', 'Usulan Karpeg/Karis', 'Layanan', 'Presensi', ...DISIPLIN_PEGAWAI, 'Dashboard Disiplin', ...BERITA, 'Halo Simpeg', 'FAQ'],
    ],
    [Role.PIMPINAN, ['Beranda', 'Daftar Pegawai', 'Struktur Organisasi', 'Laporan', 'Dokumen', ...BERITA, 'Hari Libur', 'FAQ']],
  ])('role %i melihat menu sesuai Matriks v2 + menu Fase 6–8', (role, harapan) => {
    expect(labels(role)).toEqual(harapan)
  })

  // R4: dicek dengan NIP uji (item `nipAkun` ikut) pada fase aktif DAN fase maksimum (item yang belum terbuka ikut).
  const NIP_UJI = '199001012015011001'
  const SEMUA = Object.values(Role).flatMap((role) => [ACTIVE_PHASE, Number.MAX_SAFE_INTEGER].map((fase) => [role, fase] as const))

  it('tidak ada item ber-`rilis` dengan `phase <= ACTIVE_PHASE` (rilis lebih awal sudah dibersihkan, CR-135)', () => {
    for (const [role, fase] of SEMUA) {
      for (const item of buildNav(role, fase, NIP_UJI).flatMap((g) => g.items)) {
        if (item.rilis) expect(item.phase, `${item.key} masih ber-rilis`).toBeGreaterThan(ACTIVE_PHASE)
      }
    }
  })

  it.each(SEMUA)('role %i fase %i: tanpa key duplikat (item + anak, dengan NIP)', (role, fase) => {
    const items = buildNav(role, fase, NIP_UJI).flatMap((g) => g.items)
    const keys = [...items.map((i) => i.key), ...items.flatMap((i) => (i.children ?? []).map((c) => c.key))]
    expect(new Set(keys).size).toBe(keys.length)
  })

  // R3: tujuan menu harus ada di router ASLI (nama terdaftar; path tidak jatuh ke catch-all `/:pathMatch(.*)*`).
  it.each(Object.values(Role))('role %i: setiap tujuan menu (item & anak) ter-resolve di router asli', async (role) => {
    const { default: router } = await import('@/router')
    for (const item of buildNav(role, ACTIVE_PHASE, NIP_UJI).flatMap((g) => g.items)) {
      for (const [key, to] of [[item.key, item.to], ...(item.children ?? []).map((c) => [c.key, c.to] as const)] as const) {
        if (to === undefined) continue
        const r = router.resolve(to)
        expect(r.matched.length, `${key} → ${JSON.stringify(to)}`).toBeGreaterThan(0)
        expect(r.matched.at(-1)?.path, `${key} → ${JSON.stringify(to)} jatuh ke catch-all`).not.toBe('/:pathMatch(.*)*')
      }
    }
  })

  it('Daftar Pegawai hanya role 1, 3, 4, 5, 8', () => {
    expect(rolesWith('Daftar Pegawai')).toEqual([1, 3, 4, 5, 8])
  })

  it('Struktur Organisasi untuk semua role login (dan tanpa role)', () => {
    expect(rolesWith('Struktur Organisasi')).toEqual(Object.values(Role))
    expect(labels(null)).toEqual(['Beranda', 'Struktur Organisasi', 'Portal Berita', 'Kamus Kepegawaian', 'FAQ'])
  })

  it('Pengajuan Data Umum (antrean B-04) dihapus dari menu (CR-240): diproses di Notifikasi → Butuh Approval', () => {
    expect(rolesWith('Pengajuan Data Umum', Number.MAX_SAFE_INTEGER)).toEqual([])
  })

  // CR-240 (K-5, legacy SM/*.php): Notifikasi = grup ber-submenu per role.
  const anakNotifikasi = (role: RoleCode): string[] =>
    buildNav(role)
      .flatMap((g) => g.items)
      .find((i) => i.key === 'notifikasi')
      ?.children?.map((c) => c.label) ?? []

  it.each([
    [Role.SUPER_ADMIN, ['Butuh Approval', 'Histori Approval']],
    [Role.PEGAWAI, ['Butuh Approval', 'Histori Approval', 'Notifikasi']],
    [Role.ADMIN_SATKER, ['Butuh Approval', 'Histori Approval', 'Notifikasi']],
    [Role.PTT, ['Notifikasi']],
    [Role.PPPK, ['Notifikasi']],
    [Role.ADMIN_VIEW_ESELON1, []],
    [Role.MENTERI, []],
    [Role.PIMPINAN, []],
  ])('role %i: submenu Notifikasi = %j', (role, harapan) => {
    expect(anakNotifikasi(role)).toEqual(harapan)
  })

  it('submenu Notifikasi menuju path baru; induk tanpa tujuan sendiri', () => {
    const induk = buildNav(Role.ADMIN_SATKER).flatMap((g) => g.items).find((i) => i.key === 'notifikasi')
    expect(induk?.to).toBeUndefined()
    expect(induk?.children?.map((c) => [c.key, c.to])).toEqual([
      ['notifikasi-butuh-approval', '/notifikasi/butuh-approval'],
      ['notifikasi-histori-approval', '/notifikasi/histori-approval'],
      ['notifikasi-daftar', '/notifikasi'],
    ])
  })

  it('Usulan Konket = 1, 2, 3, 6, 7 + 4, 5 lihat saja [K]', () => {
    expect(rolesWith('Konfirmasi Ketidakhadiran')).toEqual([1, 2, 3, 4, 5, 6, 7])
  })

  it('Usulan Karpeg/Karis = role 1, 2, 4, 5, 7', () => {
    expect(rolesWith('Usulan Karpeg/Karis')).toEqual([1, 2, 4, 5, 7])
  })

  it('item tanpa `to` dan tanpa anak (E-Kinerja, E-Talenta) tidak tampil; grup Karier ikut hilang, pada fase berapa pun', () => {
    for (const fase of [ACTIVE_PHASE, Number.MAX_SAFE_INTEGER]) {
      const all = Object.values(Role).flatMap((r) => labels(r, fase))
      expect(all).not.toContain('E-Kinerja')
      expect(all).not.toContain('E-Talenta')
      for (const r of Object.values(Role)) expect(buildNav(r, fase).map((g) => g.key)).not.toContain('karier')
    }
  })

  it.each(Object.values(Role).filter((r) => r !== Role.SUPER_ADMIN))('role %i tidak melihat Web Config (G-09, role 1 saja)', (role) => {
    expect(labels(role)).not.toContain('Konfigurasi Web')
  })

  it('grup tanpa item dibuang (Pegawai tidak punya grup Pengaturan; Karier kosong karena itemnya tanpa tujuan)', () => {
    expect(buildNav(Role.PEGAWAI).map((g) => g.key)).toEqual(['main', 'kepegawaian', 'disiplin', 'berita', 'bantuan'])
  })

  it('tujuan menu memakai nama route yang sama dengan router', () => {
    const items = buildNav(Role.SUPER_ADMIN).flatMap((g) => g.items)
    expect(Object.fromEntries(items.map((i) => [i.key, i.to]))).toEqual({
      home: { name: 'home' },
      pegawai: { name: 'pegawai-list' },
      struktur: { name: 'org-structure' },
      konket: { name: 'konket-usulan' },
      'karpeg-karis': { name: 'karpeg-karis-usulan' },
      'master-data': { name: 'master-data' },
      'master-ak-jf': { name: 'master-ak-jf' },
      'web-config': { name: 'web-config' },
      'hari-libur': { name: 'hari-libur' },
      users: { name: 'users' },
      petugas: undefined,
      integrasi: { name: 'integrasi-admin' },
      notifikasi: undefined,
      arsip: { name: 'arsip' },
      layanan: undefined,
      presensi: undefined,
      laporan: undefined,
      dokumen: undefined,
      // MAKE-511: menu Super Admin modul Disiplin.
      'disiplin-pengaturan': { name: 'disiplin-pengaturan', params: { tab: 'parameter' } },
      'disiplin-audit': { name: 'disiplin-audit' },
      berita: { name: 'konten-berita' },
      'konten-dibo-baca': { name: 'konten-dibo' },
      'konten-berita-kelola': { name: 'konten-berita-kelola' },
      'konten-admin': undefined,
      'form-digital': { name: 'form-digital-kelola' },
      'survei-layanan': { name: 'survei-layanan-rekap' },
      'chatbot-manager': undefined,
      'halo-admin': undefined,
      halo: { name: 'halo-simpeg' },
      faq: { name: 'faq' },
    })
  })
})

describe('buildNav — Kelola Data (profil sendiri, CR-049 ISSUE-034)', () => {
  const NIP = '199001012015011001'

  it.each([Role.PEGAWAI, Role.PTT, Role.PPPK])(
    'role %i ber-NIP: "Kelola Data" → Detail Pegawai NIP akun, paling atas di Kepegawaian',
    (role) => {
      const kepeg = buildNav(role, ACTIVE_PHASE, NIP).find((g) => g.key === 'kepegawaian')
      expect(kepeg?.items[0]).toMatchObject({ key: 'data-saya', label: 'Kelola Data', to: { name: 'pegawai-detail', params: { nip: NIP } } })
    },
  )

  it('tanpa NIP akun, atau role 1/3/4/5/8 (ikut legacy), tidak ada "Kelola Data"', () => {
    expect(labels(Role.PEGAWAI)).not.toContain('Kelola Data')
    for (const role of [Role.SUPER_ADMIN, Role.ADMIN_SATKER, Role.ADMIN_VIEW_ESELON1, Role.MENTERI, Role.PIMPINAN]) {
      expect(buildNav(role, ACTIVE_PHASE, NIP).flatMap((g) => g.items.map((i) => i.label))).not.toContain('Kelola Data')
    }
  })
})

describe('buildNav — fase 2 (sebelum B-20 penutup)', () => {
  it('menu Fase 3 tersembunyi untuk semua role', () => {
    const all = Object.values(Role).flatMap((r) => labels(r, 2))
    for (const menu of FASE3_MENUS) expect(all).not.toContain(menu)
  })

  it('Super Admin melihat menu main saja (Integrasi fase 6 tanpa `rilis` sejak CR-135 → tidak ada di fase 2)', () => {
    expect(labels(Role.SUPER_ADMIN, 2)).toEqual(['Beranda', 'Master Data', 'Konfigurasi Web', 'Hari Libur', 'Manajemen Akun', 'FAQ'])
  })
})

describe('buildNav — fase berikutnya', () => {
  it('menaikkan fase aktif memunculkan menu berikutnya lengkap dengan submenu (Laporan → 11 anak urutan legacy, MAKE-036 + CR-225)', () => {
    expect(labels(Role.SUPER_ADMIN, 4)).toContain('Layanan')
    const laporan = buildNav(Role.SUPER_ADMIN, 7)
      .flatMap((g) => g.items)
      .find((i) => i.key === 'laporan')
    expect(laporan?.children?.map((c) => c.label)).toEqual(['Unit Kerja', 'Jenis Kelamin', 'Struktural', 'Golongan', 'Strata Pendidikan', 'Usia', 'Jabatan', 'Fungsional', 'Detail Jabatan Fungsional', 'Agama', 'Kinerja'])
    expect(laporan?.children?.map((c) => c.to)).toEqual([
      '/laporan/unit-kerja',
      '/laporan/jenis-kelamin',
      '/laporan/eselon',
      '/laporan/golongan',
      '/laporan/pendidikan',
      '/laporan/usia',
      '/laporan/jabatan',
      '/laporan/fungsional',
      '/laporan/detail-jf',
      '/laporan/agama',
      '/laporan/kinerja',
    ])
  })

  it('Laporan (fase 7) = role 1, 3, 4, 5, 8 (hr/chart/*), tampil pada fase aktif 8 (CR-135), tersembunyi di fase 6', () => {
    const punya = Object.values(Role).filter((r) => buildNav(r).flatMap((g) => g.items).some((i) => i.key === 'laporan'))
    expect(punya).toEqual([1, 3, 4, 5, 8])
    expect(Object.values(Role).flatMap((r) => labels(r, 6))).not.toContain('Laporan')
  })

  it('Dokumen (fase 7, MAKE-037) = role 1, 3, 4, 5, 8 (hr/document/*), 9 anak urutan legacy (CR-227), tersembunyi di fase 6', () => {
    const punya = Object.values(Role).filter((r) => buildNav(r, 7).flatMap((g) => g.items).some((i) => i.key === 'dokumen'))
    expect(punya).toEqual([1, 3, 4, 5, 8])
    const dokumen = buildNav(Role.SUPER_ADMIN, 7)
      .flatMap((g) => g.items)
      .find((i) => i.key === 'dokumen')
    expect(dokumen?.children?.map((c) => c.label)).toEqual(['Daftar Urut Kepangkatan', 'Nominatif', 'Daftar Kenaikan Pangkat', 'Proyeksi Pensiun', 'Daftar Kenaikan Gaji Berkala', 'Tanda Jasa', 'Alamat Struktural', 'Ulang Tahun', 'Baperjakat'])
    expect(dokumen?.children?.map((c) => c.to)).toEqual([
      '/dokumen/duk',
      '/dokumen/nominatif',
      '/dokumen/kp',
      '/dokumen/pensiun',
      '/dokumen/kgb',
      '/dokumen/tanda-jasa',
      '/dokumen/alamat-struktural',
      '/dokumen/ulang-tahun',
      '/dokumen/baperjakat',
    ])
    expect(Object.values(Role).flatMap((r) => labels(r, 6))).not.toContain('Dokumen')
  })

  it('CR-223/CR-227: anak Dokumen per role ikut legacy — Admin Satker KP, Pensiun, KGB, Tanda Jasa, Ulang Tahun (tanpa Alamat); role 1/4/5/8 kesembilannya', () => {
    const anak = (role: (typeof Role)[keyof typeof Role]) =>
      buildNav(role, 7)
        .flatMap((g) => g.items)
        .find((i) => i.key === 'dokumen')
        ?.children?.map((c) => c.label)
    for (const role of [Role.SUPER_ADMIN, Role.ADMIN_VIEW_ESELON1, Role.MENTERI, Role.PIMPINAN]) {
      expect(anak(role), `role ${role}`).toEqual(['Daftar Urut Kepangkatan', 'Nominatif', 'Daftar Kenaikan Pangkat', 'Proyeksi Pensiun', 'Daftar Kenaikan Gaji Berkala', 'Tanda Jasa', 'Alamat Struktural', 'Ulang Tahun', 'Baperjakat'])
    }
    expect(anak(Role.ADMIN_SATKER)).toEqual(['Daftar Kenaikan Pangkat', 'Proyeksi Pensiun', 'Daftar Kenaikan Gaji Berkala', 'Tanda Jasa', 'Ulang Tahun'])
  })
})

describe('buildNav — Arsip (F-10, MAKE-091)', () => {
  const arsip = (role: RoleCode | null, phase?: number) =>
    buildNav(role, phase)
      .flatMap((g) => g.items)
      .find((i) => i.key === 'arsip')

  it('menu Arsip = role 1–7 (role 8 dan tanpa role tidak), menuju route `arsip`, di grup Kepegawaian', () => {
    const punya = Object.values(Role).filter((r) => arsip(r, 7) !== undefined)
    expect(punya).toEqual([1, 2, 3, 4, 5, 6, 7])
    expect(arsip(null, 7)).toBeUndefined()
    expect(arsip(Role.PEGAWAI, 7)).toMatchObject({ label: 'Arsip', to: { name: 'arsip' }, phase: 7 })
    const grup = buildNav(Role.PEGAWAI, 7).find((g) => g.items.some((i) => i.key === 'arsip'))
    expect(grup?.key).toBe('kepegawaian')
  })

  it('CR-234 (P5, legacy): role 2/6/7 melihat Arsip tepat setelah Kelola Data; admin 1/3/4/5 tetap di tempat lama (CR-302: sesudah Usulan Karpeg/Karis, atau Usulan Konket untuk role 3)', () => {
    // NIP sintetis: tanpa NIP "Kelola Data" (nipAkun) tersaring dan urutan tidak teruji (R1 P2).
    const urutan = (role: RoleCode) => buildNav(role, 7, '000000000000000001').find((g) => g.key === 'kepegawaian')!.items.map((i) => i.key)
    for (const role of [Role.PEGAWAI, Role.PTT, Role.PPPK]) {
      const k = urutan(role)
      expect(k.indexOf('data-saya'), `role ${role}`).toBeGreaterThanOrEqual(0)
      expect(k.indexOf('arsip'), `role ${role}`).toBe(k.indexOf('data-saya') + 1)
    }
    for (const role of [Role.SUPER_ADMIN, Role.ADMIN_SATKER, Role.ADMIN_VIEW_ESELON1, Role.MENTERI]) {
      const k = urutan(role)
      expect(k.filter((x) => x === 'arsip'), `role ${role}`).toHaveLength(1)
      const sebelum = k.includes('karpeg-karis') ? 'karpeg-karis' : 'konket'
      expect(k.indexOf('arsip'), `role ${role}`).toBe(k.indexOf(sebelum) + 1)
    }
  })

  it('ikut gerbang fase 7 tanpa `rilis` (QF10-3): tampil pada fase aktif 8 (CR-135), tersembunyi di fase 6', () => {
    expect(ACTIVE_PHASE).toBeGreaterThanOrEqual(7)
    expect(Object.values(Role).filter((r) => arsip(r) !== undefined)).toEqual([1, 2, 3, 4, 5, 6, 7])
    for (const role of Object.values(Role)) expect(arsip(role, 6), `role ${role}`).toBeUndefined()
    expect(arsip(Role.SUPER_ADMIN, 7)).not.toHaveProperty('rilis')
  })
})

describe('buildNav — `rilis` & `NavChild.roles` (F5-18, PRD Fase 5A §7.8.2)', () => {
  const presensi = (role: RoleCode | null, phase?: number) =>
    buildNav(role, phase)
      .flatMap((g) => g.items)
      .find((i) => i.key === 'presensi')

  it('grup Presensi (phase 5, tanpa `rilis`) tampil pada fase aktif (≥ 5) dan tersembunyi pada fase 4', () => {
    expect(ACTIVE_PHASE).toBeGreaterThanOrEqual(5)
    expect(presensi(Role.PEGAWAI)).toMatchObject({ phase: 5 })
    expect(presensi(Role.PEGAWAI)).not.toHaveProperty('rilis')
    for (const role of Object.values(Role)) expect(presensi(role, 4), `role ${role}`).toBeUndefined()
  })

  it('anak disaring per role: Presensi Saya + Slip Gaji = role 2, 6, 7', () => {
    for (const role of [Role.PEGAWAI, Role.PTT, Role.PPPK]) {
      expect(presensi(role)?.children).toEqual([
        { key: 'presensi-saya', label: 'Presensi Saya', to: '/presensi', roles: [2, 6, 7] },
        { key: 'presensi-slip-gaji', label: 'Slip Gaji', to: '/presensi/slip-gaji', roles: [2, 6, 7] },
        { key: 'presensi-tukin-saya', label: 'Laporan Tukin Saya', to: '/presensi/tukin/saya', roles: [2, 6, 7] },
      ])
    }
  })

  it('anak disaring per role: Data Presensi = role 1, 3, 4, 5 → /presensi/data', () => {
    expect(presensi(Role.MENTERI)?.children).toEqual([{ key: 'presensi-data', label: 'Data Presensi', to: '/presensi/data', roles: [1, 3, 4, 5] }])
    expect(presensi(Role.ADMIN_VIEW_ESELON1)?.children).toEqual([
      { key: 'presensi-data', label: 'Data Presensi', to: '/presensi/data', roles: [1, 3, 4, 5] },
      { key: 'presensi-rekap-kehadiran', label: 'Rekap Kehadiran', to: '/presensi/rekap-kehadiran', roles: [1, 3, 4] },
    ])
  })

  it('anak disaring per role: Kelola Slip Gaji = role 1, 3 → /presensi/slip-gaji/kelola', () => {
    for (const role of [Role.SUPER_ADMIN, Role.ADMIN_SATKER]) {
      expect(presensi(role)?.children).toEqual([
        { key: 'presensi-slip-gaji-kelola', label: 'Kelola Slip Gaji', to: '/presensi/slip-gaji/kelola', roles: [1, 3] },
        { key: 'presensi-data', label: 'Data Presensi', to: '/presensi/data', roles: [1, 3, 4, 5] },
        { key: 'presensi-tukin', label: 'Laporan Tukin', to: '/presensi/tukin', roles: [1, 3] },
        { key: 'presensi-rekap-tukin', label: 'Rekap Tukin', to: '/presensi/tukin/rekap', roles: [1, 3] },
        { key: 'presensi-rekap-kehadiran', label: 'Rekap Kehadiran', to: '/presensi/rekap-kehadiran', roles: [1, 3, 4] },
        { key: 'presensi-uang-makan', label: 'Rekap Uang Makan', to: '/presensi/uang-makan', roles: [1, 3] },
        ...(role === Role.SUPER_ADMIN
          ? [{ key: 'presensi-penyesuaian-tukin', label: 'Penyesuaian Tukin', to: '/presensi/tukin/penyesuaian', roles: [1] }]
          : []),
      ])
    }
  })

  it('grup dibuang bila tidak ada anak yang boleh dilihat role itu (role 8 tidak pernah melihat Presensi)', () => {
    expect(Object.values(Role).filter((r) => presensi(r) !== undefined)).toEqual([1, 2, 3, 4, 5, 6, 7])
    expect(presensi(Role.PIMPINAN)).toBeUndefined()
    expect(presensi(null)).toBeUndefined()
  })

  it('`rilis` tidak melewati penyaringan role dan fase lebih tinggi tetap memakai anak yang sama', () => {
    expect(presensi(Role.PIMPINAN)).toBeUndefined()
    expect(presensi(Role.PEGAWAI, 5)?.children?.map((c) => c.key)).toEqual(['presensi-saya', 'presensi-slip-gaji', 'presensi-tukin-saya'])
  })

  it('item tanpa `to` dengan children kosong tidak tampil walau fasenya lewat (E-Kinerja fase 6, CR-135)', () => {
    expect(labels(Role.SUPER_ADMIN, 5)).not.toContain('E-Kinerja')
    expect(labels(Role.SUPER_ADMIN, 6)).not.toContain('E-Kinerja')
    expect(labels(Role.SUPER_ADMIN)).not.toContain('E-Kinerja')
  })
})

describe('buildNav — grup Layanan Fase 4 per role (PRD Fase 4 §6.11.2, AC-11.5)', () => {
  const layanan = (role: RoleCode | null, phase?: number, termasukTersembunyi = false) =>
    buildNav(role, phase, null, termasukTersembunyi)
      .flatMap((g) => g.items)
      .find((i) => i.key === 'layanan')

  const anak = (role: RoleCode) => layanan(role)?.children?.map((c) => c.label)

  it.each([
    [Role.SUPER_ADMIN, ['Cuti', 'Saldo Cuti', 'Tugas Belajar', 'Peninjauan Masa Kerja', 'Status Layanan']],
    [Role.PEGAWAI, ['Cuti', 'Tugas Belajar', 'Peninjauan Masa Kerja', 'Status Layanan']],
    [Role.ADMIN_SATKER, ['Cuti', 'Saldo Cuti', 'Status Layanan']],
    [Role.ADMIN_VIEW_ESELON1, ['Status Layanan']],
    [Role.MENTERI, ['Status Layanan']],
    [Role.PTT, ['Cuti', 'Status Layanan']],
    [Role.PPPK, ['Cuti', 'Status Layanan']],
  ])('role %i melihat anak Layanan %j', (role, harapan) => {
    expect(anak(role)).toEqual(harapan)
  })

  it('role 8 dan tanpa role tidak melihat grup Layanan; CR-404: Izin Belajar tersembunyi untuk semua role tetapi tetap terdaftar', () => {
    expect(layanan(Role.PIMPINAN)).toBeUndefined()
    expect(layanan(null)).toBeUndefined()
    for (const role of Object.values(Role)) expect(anak(role) ?? [], `role ${role}`).not.toContain('Izin Belajar')
    expect(layanan(Role.PEGAWAI, undefined, true)?.children?.map((c) => c.label)).toContain('Izin Belajar')
  })

  it('tujuan menu = path route layanan', () => {
    expect(layanan(Role.SUPER_ADMIN)?.children?.map((c) => c.to)).toEqual([
      '/layanan/cuti',
      '/layanan/cuti/saldo',
      '/layanan/tb',
      '/layanan/pmk',
      '/layanan/status',
    ])
  })

  it('tersembunyi pada fase aktif 3 (sebelum penutup M7)', () => {
    expect(Object.values(Role).filter((r) => layanan(r, 3) !== undefined)).toEqual([])
  })

  it('anak menu sama dengan role route (menu tidak menjanjikan halaman yang ditolak guard)', async () => {
    const { layananRoutes } = await import('@/features/layanan/routes.layanan')
    const roleRute = (path: string) => layananRoutes.find((r) => r.path === path)?.meta?.roles
    for (const c of layanan(Role.SUPER_ADMIN, undefined, true)?.children ?? []) {
      expect(c.roles, c.key).toEqual(roleRute(c.to as string))
    }
  })
})

describe('buildNav — admin master Halo Simpeg (MAKE-073)', () => {
  const adminHalo = (role: RoleCode, fase: number) =>
    buildNav(role, fase)
      .flatMap((g) => g.items)
      .find((i) => i.key === 'halo-admin')

  it('role 1 saja, terbuka saat fase 8 (= ACTIVE_PHASE sejak CR-135, tersembunyi di fase 7); anak Kategori/Petugas/Kontak', () => {
    expect(adminHalo(Role.SUPER_ADMIN, 7)).toBeUndefined()
    expect(adminHalo(Role.SUPER_ADMIN, ACTIVE_PHASE)).toBeDefined()
    const item = adminHalo(Role.SUPER_ADMIN, 8)
    expect(item?.children?.map((c) => [c.label, c.to])).toEqual([
      ['Kategori', { name: 'halo-admin-kategori' }],
      ['Petugas', { name: 'halo-admin-petugas' }],
      ['Kontak', { name: 'halo-admin-kontak' }],
    ])
    for (const role of [Role.PEGAWAI, Role.ADMIN_SATKER, Role.ADMIN_VIEW_ESELON1, Role.MENTERI, Role.PTT, Role.PPPK, Role.PIMPINAN]) {
      expect(adminHalo(role, 8)).toBeUndefined()
    }
  })

  it('item `halo` Pusat Bantuan (CR-135): to = route `halo-simpeg`, roles = HALO_ROLES 1–7; role 8 dan tanpa role tidak melihat', () => {
    const halo = (role: RoleCode | null) =>
      buildNav(role)
        .flatMap((g) => g.items)
        .find((i) => i.key === 'halo')
    expect(halo(Role.PEGAWAI)).toMatchObject({ label: 'Halo Simpeg', to: { name: 'halo-simpeg' }, roles: [1, 2, 3, 4, 5, 6, 7], phase: 8 })
    expect(Object.values(Role).filter((r) => halo(r) !== undefined)).toEqual([1, 2, 3, 4, 5, 6, 7])
    expect(halo(Role.PIMPINAN)).toBeUndefined()
    expect(halo(null)).toBeUndefined()
    expect(buildNav(Role.PEGAWAI, 7).flatMap((g) => g.items).some((i) => i.key === 'halo')).toBe(false)
  })

  it('nama route item `halo` terdaftar di router Halo Simpeg', async () => {
    const { haloRoutes } = await import('@/features/halo-simpeg/routes.halo')
    const nama = (rs: readonly { name?: unknown; children?: readonly unknown[] }[]): unknown[] =>
      rs.flatMap((r) => [r.name, ...nama((r.children ?? []) as { name?: unknown }[])])
    expect(nama(haloRoutes as never)).toContain('halo-simpeg')
  })
})

describe('CR-302 — menu Petugas di Pengaturan; Verifikasi LKH disembunyikan', () => {
  const semuaItem = (role: RoleCode | null, tersembunyi = false) => buildNav(role, undefined, null, tersembunyi).flatMap((g) => g.items)
  const petugas = (role: RoleCode | null) => semuaItem(role).find((i) => i.key === 'petugas')
  const semuaLabel = (role: RoleCode | null) => semuaItem(role).flatMap((i) => [i.label, ...(i.children ?? []).map((c) => c.label)])

  it.each([
    [Role.SUPER_ADMIN, ['Plt dan Plh', 'Petugas Layanan', 'Petugas Approval Cuti']],
    [Role.PEGAWAI, null],
    [Role.ADMIN_SATKER, ['Plt dan Plh', 'Petugas Approval Cuti']],
    [Role.ADMIN_VIEW_ESELON1, ['Plt dan Plh']],
    [Role.MENTERI, ['Plt dan Plh']],
    [Role.PTT, null],
    [Role.PPPK, null],
    [Role.PIMPINAN, null],
  ])('role %i: anak menu Petugas = %j (role tiap item tetap)', (role, harapan) => {
    expect(petugas(role)?.children?.map((c) => c.label) ?? null).toEqual(harapan)
  })

  it('induk Petugas ada di grup Pengaturan sesudah Manajemen Akun, tanpa tujuan sendiri; alamat anak tidak berubah', () => {
    const grup = buildNav(Role.SUPER_ADMIN).find((g) => g.key === 'pengaturan')!
    const kunci = grup.items.map((i) => i.key)
    expect(kunci.indexOf('petugas')).toBe(kunci.indexOf('users') + 1)
    expect(petugas(Role.SUPER_ADMIN)?.to).toBeUndefined()
    expect(petugas(Role.SUPER_ADMIN)?.children?.map((c) => [c.key, c.to])).toEqual([
      ['penugasan', { name: 'penugasan' }],
      ['layanan-petugas', '/layanan/petugas'],
      ['layanan-cuti-petugas-approval', '/layanan/cuti/petugas-approval'],
    ])
  })

  it('ketiga item tidak lagi ada di Kepegawaian/Layanan; Saldo Cuti tetap di Layanan', () => {
    const kepegawaian = buildNav(Role.SUPER_ADMIN).find((g) => g.key === 'kepegawaian')!
    const label = kepegawaian.items.flatMap((i) => [i.label, ...(i.children ?? []).map((c) => c.label)])
    for (const l of ['Plt dan Plh', 'Petugas Layanan', 'Petugas Approval Cuti']) expect(label).not.toContain(l)
    expect(label).toContain('Saldo Cuti')
  })

  it('anak Petugas sama dengan role route (menu tidak menjanjikan halaman yang ditolak guard)', async () => {
    const { default: router } = await import('@/router')
    for (const c of petugas(Role.SUPER_ADMIN)?.children ?? []) expect(c.roles, c.key).toEqual(router.resolve(c.to).meta.roles)
  })

  it.each(Object.values(Role))('role %i: Verifikasi LKH tidak ada di menu (item maupun anak)', (role) => {
    expect(semuaLabel(role)).not.toContain('Verifikasi LKH')
  })

  it('Verifikasi LKH tetap terdaftar (hidden) untuk role 1, 2, 3, 6, 7 dengan tujuan route yang sama', () => {
    const punya = Object.values(Role).filter((r) => semuaItem(r, true).some((i) => i.key === 'lkh-verifikasi'))
    expect(punya).toEqual([1, 2, 3, 6, 7])
    expect(semuaItem(Role.PEGAWAI, true).find((i) => i.key === 'lkh-verifikasi')).toMatchObject({ hidden: true, to: { name: 'lkh-verifikasi' } })
  })

  it('route /lkh/verifikasi tetap ada di router asli dengan role yang sama', async () => {
    const { default: router } = await import('@/router')
    const r = router.resolve('/lkh/verifikasi')
    expect(r.name).toBe('lkh-verifikasi')
    expect(r.meta.roles).toEqual([1, 2, 3, 6, 7])
  })
})

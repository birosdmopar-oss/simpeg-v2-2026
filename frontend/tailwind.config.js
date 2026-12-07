/** @type {import('tailwindcss').Config} */

// Token desain diambil langsung dari "Laporan Redesign Simpeg Kemenpar rev1" bab 3 (UI Components):
// 3.1 Typhography, 3.2 Palet Warna, 3.3 Tombol, 3.4 Input, 3.5 Dropdown, 3.6 Checkbox, 3.7 Avatars.
// Nilai `legacy` (ADR-020) dipertahankan sampai halaman lama selesai dimigrasi ke shell redesign.
//
// CR-194 (izin #26, K1/D1/D2): token V5 "Liquid Glass" menjadi default global. Nama token lama tetap (kelas pemakai
// tidak perlu diganti), nilainya dipetakan ke peran V5 (spesifikasi desainer §2):
//   brand.primary   #1C3964 → #2D3F9A  navy: aksi utama/tombol Primary, sidebar aktif, topbar, heading
//   brand.tertiary  #217AFF → #4560E6  biru aktif/fokus: ring fokus, tab/halaman aktif, checkbox/radio, pilihan
//   brand.secondary #FFC043 → #EEF1FE  latar terpilih (primary-subtle): tab pill aktif, cincin avatar
//   brand.link      (baru)    #3D58D8  teks tautan
//   brand.accent    (baru)    #B85A00  CTA halaman "Tambah …" (dipakai mulai CR-195)
export default {
  content: ['./index.html', './src/**/*.{vue,ts}'],
  theme: {
    extend: {
      colors: {
        // 3.2.1 Warna Primer — nilai V5 (CR-194), lihat tabel pemetaan di atas.
        brand: {
          primary: { DEFAULT: '#2D3F9A', hover: '#3A52CC', pressed: '#22348B' }, // navy V5
          secondary: '#EEF1FE', // V5 brand/primary-subtle — latar item terpilih (dulu kuning #FFC043)
          tertiary: '#4560E6', // V5 brand/blue — aktif & fokus (dulu biru aksi #217AFF)
          link: '#3D58D8', // V5 brand/link — teks tautan
          accent: { DEFAULT: '#B85A00', hover: '#9E4D00' }, // V5 brand/accent — CTA "Tambah …"
        },
        // 3.2.2 Warna Semantik — nilai V5 (CR-194 R1, spesifikasi §2 color/status/*): DEFAULT = warna status (ikon,
        // titik, border, latar tombol), `soft` = tint latar (V5 *-subtle), `strong` = teks di atas tint/putih (>= 4,5:1).
        // Dulu: success #28C76F/#E6F8EF, warning #FF9F43/#FFF2E4, danger #EA5455/#FDEBEB, info #00BAD1/#E0F7FA.
        success: { DEFAULT: '#22A06B', soft: '#E6F7EF', strong: '#11774A' },
        warning: { DEFAULT: '#F59E0B', soft: '#FEF4E2', strong: '#8A5208' },
        danger: { DEFAULT: '#D70015', soft: '#FDECEE', strong: '#A50011' },
        info: { DEFAULT: '#1593C9', soft: '#E6F4FB', strong: '#0B6690' },
        muted: { DEFAULT: '#82868B', soft: '#F1F2F3' },
        // Status presensi harian (laporan Presensi 5C): DEFAULT = warna teks, soft = latar chip/baris, titik = penanda legenda.
        // Pasangan DEFAULT/soft >= 4,5:1 (diuji di features/presensi/__tests__/statusPresensi.spec.ts).
        status: {
          kuning: { DEFAULT: '#8a5b00', soft: '#FFF2E4', titik: '#FF9F43' },
          merah: { DEFAULT: '#a82d2e', soft: '#FDEBEB', titik: '#EA5455' },
          jingga: { DEFAULT: '#8f3f00', soft: '#FFE9D6', titik: '#F97316' },
          biru: { DEFAULT: '#006672', soft: '#E0F7FA', titik: '#00BAD1' },
          abu: { DEFAULT: '#475569', soft: '#F1F5F9', titik: '#94A3B8' },
          hijau: { DEFAULT: '#13753d', soft: '#E6F8EF', titik: '#28C76F' },
          ungu: { DEFAULT: '#5b3f8c', soft: '#EFE9F7', titik: '#6F519D' },
          pink: { DEFAULT: '#9c1f5a', soft: '#FBE6F0', titik: '#D5317C' },
        },
        legacy: {
          primary: '#1A237E',
          accent: '#E53935',
        },
        // CR-190: token SIMPEG V5 "Liquid Glass" (spesifikasi desainer §2, keputusan D1). Dipakai halaman auth
        // (layout AuthCardLayout + prop `appearance="v5"`) dan komponen V5; nilainya sama dengan peran brand.* di atas.
        v5: {
          primary: { DEFAULT: '#2D3F9A', hover: '#3A52CC', pressed: '#22348B' },
          blue: '#4560E6', // ring fokus
          link: '#3D58D8',
          text: { DEFAULT: '#1D1D1F', secondary: '#48484D', muted: '#636369', disabled: '#AEAEB2' },
          page: '#EEF1F8',
          border: { DEFAULT: 'rgb(60 60 67 / 0.16)', subtle: 'rgb(60 60 67 / 0.08)', strong: '#8E8E93', hover: 'rgb(60 60 67 / 0.28)' },
          disabled: 'rgb(120 120 128 / 0.12)', // surface/disabled; juga isi Button Secondary
          secondary: { hover: 'rgb(120 120 128 / 0.18)', pressed: 'rgb(120 120 128 / 0.24)' },
          field: 'rgb(255 255 255 / 0.72)',
          error: { DEFAULT: '#D70015', subtle: '#FDECEE', strong: '#A50011' },
          success: { DEFAULT: '#22A06B', subtle: '#E6F7EF', strong: '#11774A' },
          warning: { DEFAULT: '#F59E0B', subtle: '#FEF4E2', strong: '#8A5208' },
          info: { DEFAULT: '#1593C9', subtle: '#E6F4FB', strong: '#0B6690' },
        },
      },
      fontFamily: {
        // CR-194 (D2): Inter self-host (@fontsource-variable/inter, OFL; diimpor di main.ts) untuk seluruh aplikasi,
        // menggantikan Public Sans dari Google Fonts.
        sans: ['"Inter Variable"', 'Inter', 'system-ui', 'sans-serif'],
        // CR-190: alias lama layout auth; sama dengan `sans`.
        v5: ['"Inter Variable"', 'Inter', 'system-ui', 'sans-serif'],
      },
      // 3.1 Typhography — ukuran/line-height/weight persis dari tabel dokumen.
      fontSize: {
        h1: ['2.875rem', { lineHeight: '4.25rem', fontWeight: '500' }], // 46/68
        h2: ['2.375rem', { lineHeight: '3.5rem', fontWeight: '500' }], // 38/56
        h3: ['1.75rem', { lineHeight: '2.625rem', fontWeight: '500' }], // 28/42
        h4: ['1.5rem', { lineHeight: '2.375rem', fontWeight: '500' }], // 24/38
        h5: ['1.125rem', { lineHeight: '1.75rem', fontWeight: '500' }], // 18/28
        h6: ['0.9375rem', { lineHeight: '1.375rem', fontWeight: '500' }], // 15/22
        subtitle1: ['0.9375rem', { lineHeight: '1.375rem', fontWeight: '400' }], // 15/22
        subtitle2: ['0.8125rem', { lineHeight: '1.25rem', fontWeight: '400' }], // 13/20
        body1: ['0.9375rem', { lineHeight: '1.375rem', fontWeight: '400' }], // 15/22
        body2: ['0.8125rem', { lineHeight: '1.25rem', fontWeight: '400' }], // 13/20
        caption: ['0.8125rem', { lineHeight: '1.125rem', fontWeight: '400' }], // 13/18
        overline: ['0.75rem', { lineHeight: '0.875rem', fontWeight: '400', letterSpacing: '0.08em' }], // 12/14
      },
      borderRadius: {
        card: '0.875rem', // radius kartu & panel pada mockup redesign
        // CR-190: radius V5 (aditif; rounded-lg/xl/2xl bawaan tidak berubah).
        'v5-sm': '0.625rem',
        'v5-md': '0.75rem',
        'v5-lg': '1.125rem',
        'v5-xl': '1.5rem',
        'v5-2xl': '1.875rem',
        // CR-194: pill V5 (radius/full 999).
        'v5-pill': '999px',
      },
      boxShadow: {
        card: '0 1px 2px 0 rgb(16 24 40 / 0.04), 0 1px 3px 0 rgb(16 24 40 / 0.06)',
        panel: '0 8px 24px -8px rgb(16 24 40 / 0.12)',
        float: '0 12px 32px -12px rgb(28 57 100 / 0.28)',
        // Pemisah kolom yang menempel di kanan tabel (kolom Aksi sticky, CR-038) saat ada isi tergulir di bawahnya.
        'sticky-end': '-8px 0 8px -8px rgb(16 24 40 / 0.18)',
        // CR-190: efek V5 (Liquid Glass Card, Shadow/Button Primary). Ring fokus V5 memakai utilitas ring-v5-blue/ring-v5-error + ring-offset putih.
        'v5-card': 'inset 0 1px 0 0 rgb(255 255 255 / 0.95), 0 30px 80px -16px rgb(28 33 64 / 0.28), 0 2px 8px 0 rgb(28 33 64 / 0.06)',
        'v5-button': '0 4px 14px 0 rgb(45 63 154 / 0.35), inset 0 1px 0 0 rgb(255 255 255 / 0.28)',
        // CR-194: efek V5 lain (spesifikasi §2 Effects). Material kaca lengkap ada sebagai kelas di assets/main.css.
        'v5-button-accent': '0 4px 14px 0 rgb(184 90 0 / 0.32), inset 0 1px 0 0 rgb(255 255 255 / 0.28)',
        'v5-glass-thin': 'inset 0 1px 0 0 rgb(255 255 255 / 0.9), 0 2px 1px 0 rgb(28 33 64 / 0.03), 0 20px 6px -20px rgb(28 33 64 / 0.08)',
        'v5-glass-regular': 'inset 0 1px 0 0 rgb(255 255 255 / 0.9), 0 2px 1px 0 rgb(28 33 64 / 0.04), 0 10px 32px 0 rgb(28 33 64 / 0.10)',
        'v5-glass-thick': 'inset 0 1px 0 0 rgb(255 255 255 / 0.95), 0 6px 2px -4px rgb(28 33 64 / 0.06), 0 24px 64px 0 rgb(28 33 64 / 0.20)',
      },
      transitionDuration: {
        DEFAULT: '150ms',
      },
    },
  },
  plugins: [],
}

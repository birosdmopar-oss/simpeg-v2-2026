/** CR-397 (U-62): "Rp." dan angka jumlah bersih di kotak abu selalu satu baris. */
import { mount } from '@vue/test-utils'
import { expect, it } from 'vitest'

import SlipGajiKartu from '../components/SlipGajiKartu.vue'

it('jumlah bersih GPP dan TK tidak boleh patah baris', () => {
  const nol = { bersih_gpp: '3200000.00', bersih_2: '1850000.00' }
  const slip = {
    periode: '2026-09',
    label: 'September 2026',
    rincian: nol,
    ringkasan: { ...nol, jumlah_penghasilan_gpp: '0.00', jumlah_potongan_gpp: '0.00', bersih_tk: '0.00', uang_makan: '0.00', total_penghasilan: '5050000.00' },
    uang_makan: { nominal: '0.00', hari: null, periode_kehadiran: null, tersedia: false },
    pegawai: { nip: '1', nama: 'Pegawai Uji', pangkat: '', jabatan: '', unit: '', satker: '' },
  }
  const wrapper = mount(SlipGajiKartu, { props: { slip } as never })
  for (const id of ['slip-bersih-gpp-kolom', 'slip-bersih-2']) {
    expect(wrapper.get(`[data-testid="${id}"]`).classes(), id).toContain('whitespace-nowrap')
  }
})

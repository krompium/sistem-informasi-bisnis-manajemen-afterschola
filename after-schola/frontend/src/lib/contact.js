// Nomor WhatsApp admin dari env frontend agar tidak hardcoded di banyak komponen.
const RAW_WHATSAPP = import.meta.env.VITE_ADMIN_WHATSAPP || '6282338089915'

export function whatsappLink(text = 'Halo AfterSchola, saya ingin bertanya.') {
  const phone = String(RAW_WHATSAPP).replace(/\D/g, '')
  return `https://wa.me/${phone}?text=${encodeURIComponent(text)}`
}

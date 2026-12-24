/* Mỗi tiệm chỉ cần sửa file này. Giá lấy từ trang đặt lịch của tiệm ngày 23/12/2026. */
window.SALON = {
  // Link đặt lịch của tiệm, ví dụ: https://gofabooking.com/b/ten-tiem
  bookingUrl: 'https://gofabooking.com/b/pro-nails-spa',
  /* Từ thiết kế suy ra các dịch vụ cần chọn khi đặt lịch.
     d = thiết kế; trả về [tên dịch vụ đúng như trên trang đặt lịch, giá, true nếu là "giá từ"] */
  services(d) {
    const n = d.nails, count = f => n.filter(f).length * 2, out = []; // x2 vì hai bàn tay
    const special = ['ombre', 'french', 'double', 'diagonal', 'vtip', 'none'];
    out.push(count(x => x.art === 'ombre') ? ['Solar/ Ombre nails, full set', 65] : ['Full set with regular color, full set', 40]);
    if (n.some(x => x.shape >= 3)) out.push(['Special shape', 5]);
    if (n.some(x => x.len >= 2)) out.push(['Extra length', 0, true]);
    const chrome = count(x => x.finish === 'chrome'); if (chrome) out.push(['Chrome', chrome <= 2 ? 5 : chrome <= 4 ? 10 : 15, true]);
    if (count(x => x.finish === 'cateye')) out.push(['Cat eye', 10]);
    if (count(x => ['french', 'double', 'diagonal', 'vtip'].includes(x.art))) out.push(['French (color) tips', 15, true]);
    const art = count(x => !special.includes(x.art) || x.text || x.gem !== 'none');
    if (art) out.push(art === 10 ? ['Full nail art design', 20, true] : ['Nail art design', 5, true]);
    return out;
  },
  menu: [
    ['Nail enhancements', [['Full set, regular color', '$40'], ['Fill in, regular color', '$35'], ['Solar or ombré, full set', '$65'], ['Gel X or builder gel, full set', '$65']]],
    ['Dipping powder', [['Overlay', '$43'], ['Ombré overlay', '$55'], ['French color tips', '+$10'], ['Add manicure', '+$10']]],
    ['Manicures', [['Regular', '$25'], ['Natural smooth', '$40'], ['Gel', '$40'], ['French color tips', '+$10']]],
    ['Pedicures', [['Basic', '$30'], ['Tropical', '$40'], ['Volcano spa', '$55'], ['Pro deluxe', '$75']]]
  ]
};

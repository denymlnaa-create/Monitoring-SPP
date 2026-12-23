/**
 * Konfigurasi Tailwind CSS v3 untuk semua halaman (login, dashboard, rekap, riwayat, panduan).
 *
 * Hasil build ada di public/css/app.css dan ikut di-commit, jadi server tidak butuh Node.
 * Setelah menambah atau mengubah kelas Tailwind di resources/views atau public/js,
 * jalankan `npm run build` (atau biarkan `npm run dev` / `composer dev` memantau perubahan).
 * Kelas hanya ikut terbangun bila tertulis utuh di file sumber: jangan merakit nama kelas
 * dari potongan string (misalnya 'bg-' + warna).
 */

/** @type {import('tailwindcss').Config} */
export default {
    content: ['./resources/views/**/*.blade.php', './public/js/**/*.js'],
    theme: {
        extend: {
            fontFamily: {
                sans: ['"Plus Jakarta Sans"', 'sans-serif'],
            },
            colors: {
                kementan: {
                    50: '#f0fdf4',
                    100: '#dcfce7',
                    600: '#16a34a',
                    700: '#15803d',
                    800: '#165a36',
                    900: '#0e5935',
                },
            },
        },
    },
    plugins: [],
};

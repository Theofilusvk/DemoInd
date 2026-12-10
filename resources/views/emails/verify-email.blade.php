<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Verifikasi Email Akun DemoInd</title>
</head>
<body style="margin:0;padding:0;background-color:#f5f7ee;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#1c2417;">
  <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background-color:#f5f7ee;padding:32px 16px;">
    <tr>
      <td align="center">
        <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:560px;background-color:#ffffff;border:1px solid #d7dec9;border-radius:10px;overflow:hidden;">
          <tr>
            <td style="height:6px;background:linear-gradient(90deg,#1c2417 0%,#3a4b2c 55%,#d9f26b 100%);"></td>
          </tr>
          <tr>
            <td style="padding:28px 32px 16px 32px;">
              <p style="margin:0 0 8px 0;font-size:12px;font-weight:700;letter-spacing:0.08em;text-transform:uppercase;color:#5a6650;">
                DemoInd · Verifikasi Akun
              </p>
              <h1 style="margin:0 0 12px 0;font-size:22px;line-height:1.3;font-weight:700;color:#1c2417;">
                Halo, {{ $user->name }}!
              </h1>
              <p style="margin:0 0 20px 0;font-size:14px;line-height:1.6;color:#3d4834;">
                Terima kasih sudah mendaftar di <strong>DemoInd</strong>. Klik tombol di bawah ini untuk memverifikasi alamat email Anda dan mengaktifkan akun deployment Anda.
              </p>
              <table role="presentation" cellspacing="0" cellpadding="0" style="margin:24px 0;">
                <tr>
                  <td style="border-radius:8px;background-color:#1c2417;">
                    <a
                      href="{{ $verificationUrl }}"
                      target="_blank"
                      rel="noopener noreferrer"
                      style="display:inline-block;padding:12px 24px;font-size:14px;font-weight:600;color:#d9f26b;text-decoration:none;border-radius:8px;"
                    >
                      Verifikasi Email Sekarang
                    </a>
                  </td>
                </tr>
              </table>
              <p style="margin:0 0 8px 0;font-size:12px;line-height:1.6;color:#5a6650;">
                Tautan verifikasi ini berlaku selama <strong>60 menit</strong>. Jika tombol di atas tidak berfungsi, salin dan buka tautan berikut di browser Anda:
              </p>
              <p style="margin:0 0 16px 0;padding:10px 12px;background-color:#f5f7ee;border:1px solid #d7dec9;border-radius:6px;font-family:monospace;font-size:11px;line-height:1.5;word-break:break-all;color:#1c2417;">
                {{ $verificationUrl }}
              </p>
              <p style="margin:0;font-size:12px;line-height:1.5;color:#748069;">
                Jika Anda tidak merasa mendaftar di DemoInd, Anda dapat mengabaikan email ini dengan aman.
              </p>
            </td>
          </tr>
          <tr>
            <td style="padding:16px 32px;background-color:#fafbf5;border-top:1px solid #e4ead9;font-size:11px;color:#748069;">
              &copy; {{ date('Y') }} DemoInd. Dikirim otomatis melalui layanan SMTP DemoInd.
            </td>
          </tr>
        </table>
      </td>
    </tr>
  </table>
</body>
</html>

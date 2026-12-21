using System.Diagnostics;
using System.Security.Cryptography;
using System.Text.Json;

namespace Nro2Launcher;

internal static class Program
{
    [STAThread]
    private static void Main()
    {
        using var singleInstance = new Mutex(true, "NRO2-Launcher", out var firstInstance);
        if (!firstInstance) return;
        ApplicationConfiguration.Initialize();
        Application.Run(new LauncherForm());
    }
}

internal sealed record GameFile(string Path, string Sha256, long Size);
internal sealed record GameManifest(string Version, GameFile[] Files);

internal sealed class LauncherForm : Form
{
    private static readonly Uri BaseUri = new("http://180.93.36.20/download/pc/");
    private readonly HttpClient http = new() { Timeout = TimeSpan.FromMinutes(10) };
    private readonly Label status = new() { Location = new Point(150, 78), Size = new Size(320, 55), TextAlign = ContentAlignment.MiddleLeft, Text = "Đang chuẩn bị...", AutoEllipsis = true };
    private readonly ProgressBar progress = new() { Location = new Point(20, 155), Size = new Size(450, 20) };
    private readonly Button retry = new() { Location = new Point(165, 190), Size = new Size(170, 38), Text = "Thử lại", Visible = false };

    public LauncherForm()
    {
        Text = "Ngọc Rồng 2 Launcher";
        ClientSize = new Size(490, 245);
        FormBorderStyle = FormBorderStyle.FixedSingle;
        MaximizeBox = false;
        StartPosition = FormStartPosition.CenterScreen;
        BackColor = Color.FromArgb(255, 247, 229);
        Font = new Font("Segoe UI", 10);
        using var logoStream = typeof(LauncherForm).Assembly.GetManifestResourceStream("NRO2.LauncherLogo")
            ?? throw new InvalidDataException("Thiếu logo launcher.");
        using var logoImage = Image.FromStream(logoStream);
        Controls.Add(new PictureBox
        {
            Location = new Point(20, 20), Size = new Size(112, 112),
            SizeMode = PictureBoxSizeMode.Zoom, Image = new Bitmap(logoImage)
        });
        using var iconStream = typeof(LauncherForm).Assembly.GetManifestResourceStream("NRO2.LauncherIcon")
            ?? throw new InvalidDataException("Thiếu icon launcher.");
        Icon = new Icon(iconStream);
        Controls.Add(new Label
        {
            Location = new Point(150, 29), Size = new Size(320, 38),
            Text = "NGỌC RỒNG 2", Font = new Font("Segoe UI", 19, FontStyle.Bold),
            ForeColor = Color.FromArgb(151, 51, 16)
        });
        retry.BackColor = Color.FromArgb(196, 78, 30);
        retry.ForeColor = Color.White;
        retry.FlatStyle = FlatStyle.Flat;
        Controls.Add(retry);
        Controls.Add(progress);
        Controls.Add(status);
        retry.Click += async (_, _) => await UpdateAndPlayAsync();
        Shown += async (_, _) => await UpdateAndPlayAsync();
        FormClosed += (_, _) => http.Dispose();
    }

    private async Task UpdateAndPlayAsync()
    {
        retry.Visible = false;
        var gameRoot = Path.GetFullPath(Path.Combine(AppContext.BaseDirectory, "game"));
        try
        {
            status.Text = "Đang kiểm tra phiên bản...";
            using var response = await http.GetAsync(new Uri(BaseUri, "manifest.json"));
            response.EnsureSuccessStatusCode();
            var manifestBytes = await response.Content.ReadAsByteArrayAsync();
            var signatureText = await http.GetStringAsync(new Uri(BaseUri, "manifest.sig"));
            using var publicKey = typeof(LauncherForm).Assembly.GetManifestResourceStream("NRO2.ManifestPublicKey")
                ?? throw new InvalidDataException("Thiếu khóa xác minh bản cập nhật.");
            using var reader = new StreamReader(publicKey);
            using var rsa = RSA.Create();
            rsa.ImportFromPem(reader.ReadToEnd());
            if (!rsa.VerifyData(manifestBytes, Convert.FromBase64String(signatureText.Trim()), HashAlgorithmName.SHA256, RSASignaturePadding.Pss))
                throw new InvalidDataException("Chữ ký bản cập nhật không hợp lệ.");
            var manifest = JsonSerializer.Deserialize<GameManifest>(manifestBytes,
                new JsonSerializerOptions { PropertyNameCaseInsensitive = true });
            if (manifest?.Files is not { Length: > 0 }) throw new InvalidDataException("Danh sách tệp cập nhật trống.");
            Directory.CreateDirectory(gameRoot);
            progress.Maximum = manifest.Files.Length;
            progress.Value = 0;

            var updatedFiles = 0;
            foreach (var file in manifest.Files)
            {
                var relative = file.Path.Replace('\\', '/');
                if (relative.StartsWith('/') || relative.Split('/').Any(p => p is ".." or "" or ".") ||
                    Uri.TryCreate(relative, UriKind.Absolute, out _))
                    throw new InvalidDataException("Đường dẫn tệp cập nhật không hợp lệ.");
                var target = Path.GetFullPath(Path.Combine(gameRoot, relative));
                if (!target.StartsWith(gameRoot + Path.DirectorySeparatorChar, StringComparison.OrdinalIgnoreCase))
                    throw new InvalidDataException("Đường dẫn tệp vượt ngoài thư mục game.");
                if (File.Exists(target) && new FileInfo(target).Length == file.Size &&
                    await HashAsync(target) == file.Sha256.ToLowerInvariant())
                {
                    progress.Value++;
                    continue;
                }

                status.Text = $"Đang tải {relative} ({progress.Value + 1}/{progress.Maximum})";
                Directory.CreateDirectory(Path.GetDirectoryName(target)!);
                var temporary = target + ".download";
                try
                {
                    using var download = await http.GetAsync(new Uri(BaseUri, relative), HttpCompletionOption.ResponseHeadersRead);
                    download.EnsureSuccessStatusCode();
                    await using (var source = await download.Content.ReadAsStreamAsync())
                    await using (var destination = new FileStream(temporary, FileMode.Create, FileAccess.Write, FileShare.None))
                        await source.CopyToAsync(destination);
                    if (new FileInfo(temporary).Length != file.Size || await HashAsync(temporary) != file.Sha256.ToLowerInvariant())
                        throw new InvalidDataException($"Tệp {relative} không khớp mã kiểm tra.");
                    File.Move(temporary, target, true);
                }
                finally
                {
                    if (File.Exists(temporary)) File.Delete(temporary);
                }
                updatedFiles++;
                progress.Value++;
            }

            var executable = Path.Combine(gameRoot, "NRO2.exe");
            if (!File.Exists(executable)) throw new FileNotFoundException("Thiếu tệp chạy game.", executable);
            status.Text = updatedFiles == 0
                ? $"Bản {manifest.Version} đã mới nhất. Đang mở game..."
                : $"Đã cập nhật {updatedFiles} tệp của bản {manifest.Version}. Đang mở game...";
            Process.Start(new ProcessStartInfo(executable) { WorkingDirectory = gameRoot, UseShellExecute = true });
            Close();
        }
        catch (Exception ex)
        {
            status.Text = "Không thể mở game: " + ex.Message;
            retry.Visible = true;
        }
    }

    private static async Task<string> HashAsync(string path)
    {
        await using var stream = File.OpenRead(path);
        return Convert.ToHexString(await SHA256.HashDataAsync(stream)).ToLowerInvariant();
    }
}

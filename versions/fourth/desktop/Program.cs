using System;
using System.ComponentModel;
using System.Diagnostics;
using System.IO;
using System.Windows.Forms;

internal static class Program
{
    [STAThread]
    private static int Main()
    {
        var folders = new[]
        {
            Environment.SpecialFolder.ProgramFilesX86,
            Environment.SpecialFolder.ProgramFiles,
            Environment.SpecialFolder.LocalApplicationData
        };
        bool foundEdge = false;

        foreach (var folder in folders)
        {
            string root = Environment.GetFolderPath(folder);
            if (string.IsNullOrEmpty(root))
                continue;

            string edgePath = Path.Combine(root, @"Microsoft\Edge\Application\msedge.exe");
            if (!File.Exists(edgePath))
                continue;

            foundEdge = true;
            var startInfo = new ProcessStartInfo
            {
                FileName = edgePath,
                Arguments = "--app=https://stajtakipsistemi.com/schools",
                UseShellExecute = false
            };
            try
            {
                using (Process edge = Process.Start(startInfo))
                {
                    if (edge != null)
                        return 0;
                }
            }
            catch (Win32Exception)
            {
                // Another installed copy of Edge may still work.
            }
        }

        string message = foundEdge
            ? "Microsoft Edge başlatılamadı. Edge'i açmayı deneyip STS Okul'u yeniden çalıştırın."
            : "Microsoft Edge bulunamadı. Edge'i yükleyip STS Okul'u yeniden açın.";
        MessageBox.Show(message, "STS Okul", MessageBoxButtons.OK, MessageBoxIcon.Error);
        return 1;
    }
}

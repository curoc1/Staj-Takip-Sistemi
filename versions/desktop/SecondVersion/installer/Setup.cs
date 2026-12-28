using System;
using System.Linq;
using System.IO;
using System.Diagnostics;
using System.Reflection;
using System.Windows;
using System.Windows.Controls;
using System.Windows.Media.Imaging;
using System.Windows.Markup;
using System.Threading.Tasks;
using Forms = System.Windows.Forms;
[assembly: AssemblyTitle("STS Masaüstü Kurulumu")]
[assembly: AssemblyVersion("2.1.0.0")]
[assembly: AssemblyProduct("Staj Takip Sistemi")]
static class Setup {
    static Window window;
    static bool busy, complete;
    static string target;
    static T Ui<T>(string name) where T:class { return (T)window.FindName(name); }
    static Stream Resource(string name) { return Assembly.GetExecutingAssembly().GetManifestResourceStream(name); }
    static void Location(string folder) {
        target=Path.Combine(folder,"sts-desktop");
        var dest=Ui<TextBlock>("Destination");
        dest.Text=target;
        dest.ToolTip=target;
    }
    static void Install(string path) {
        if (Directory.Exists(path) && Directory.EnumerateFileSystemEntries(path).Any() && !File.Exists(Path.Combine(path,"STS.exe")))
            throw new IOException("Bu klasörde başka dosyalar var. Farklı bir konum seçin.");
        var temp=Path.Combine(Path.GetTempPath(),"STS-"+Guid.NewGuid().ToString("N")+".exe");
        try {
            using(var source=Resource("installer.exe"))
            using(var output=new FileStream(temp,FileMode.CreateNew,FileAccess.Write,FileShare.None)) source.CopyTo(output);
            using(var child=Process.Start(new ProcessStartInfo(temp,"/S /D="+path){UseShellExecute=false})){
                child.WaitForExit();
                if(child.ExitCode!=0 || !File.Exists(Path.Combine(path,"STS.exe")))
                    throw new IOException("Kurulum tamamlanamadı. Açık STS pencerelerini kapatın ve klasör iznini kontrol edin.");
            }
        } finally { try { File.Delete(temp); } catch(IOException) {} catch(UnauthorizedAccessException) {} }
    }
    static async void Start(object sender,RoutedEventArgs args) {
        if(busy)return;
        var main=Ui<Button>("Primary"); var cancel=Ui<Button>("Cancel"); var title=Ui<TextBlock>("Heading");
        var progress=Ui<ProgressBar>("Progress"); var options=Ui<StackPanel>("Options");
        var text=Ui<TextBlock>("Intro"); var status=Ui<TextBlock>("Status"); var step=Ui<TextBlock>("Step");
        if(complete) {
            try { Process.Start(new ProcessStartInfo(Path.Combine(target,"STS.exe")){UseShellExecute=false,WorkingDirectory=target});window.Close(); }
            catch(Exception e){status.Text=e.Message;}
            return;
        }
        busy=true;
        main.IsEnabled=cancel.IsEnabled=false;
        options.Visibility=Visibility.Collapsed;
        title.Text="STS Masaüstü kuruluyor";
        text.Text="Uygulama dosyaları ve kısayollar hazırlanıyor.";
        main.Content="Kuruluyor…";step.Text="02   /   Kurulum";
        progress.Visibility=Visibility.Visible;progress.IsIndeterminate=true;
        status.Text="Lütfen kurulum bitene kadar pencereyi açık tutun.";
        try {
            await Task.Run(()=>Install(target));
            complete=true;title.Text="Kurulum tamamlandı";
            text.Text="STS Masaüstü kullanıma hazır. Uygulamayı şimdi veya masaüstü kısayolundan açabilirsiniz.";
            progress.IsIndeterminate=false;progress.Value=100;
            main.Content="STS’yi aç";cancel.Content="Kapat";step.Text="03   /   Hazır";
            status.Text="İlk açılışta okulunuzun kullandığı tasarımı seçin.";
        } catch(Exception e){
            title.Text="Kurulum tamamlanamadı";text.Text="Konumu kontrol edip tekrar deneyin.";
            main.Content="Tekrar dene";step.Text="01   /   Hazırlık";
            progress.Visibility=Visibility.Collapsed;options.Visibility=Visibility.Visible;
            status.Text=e.Message;
        } finally {busy=false;main.IsEnabled=cancel.IsEnabled=true;}
    }
    [STAThread] static int Main() {
        try {
            using(var stream=Resource("Setup.xaml")) window=(Window)XamlReader.Load(stream);
            var icon=new BitmapImage();
            using(var png=Resource("logo.png")){icon.BeginInit();icon.CacheOption=BitmapCacheOption.OnLoad;icon.StreamSource=png;icon.EndInit();}
            Ui<Image>("Logo").Source=window.Icon=icon;
            Location(Path.Combine(Environment.GetFolderPath(Environment.SpecialFolder.LocalApplicationData),"Programs"));
            Ui<Button>("Browse").Click+=(a,b)=>{
                using(var picker=new Forms.FolderBrowserDialog()){
                    picker.Description="STS için bir üst klasör seçin. Uygulama sts-desktop alt klasörüne kurulacak.";
                    if(picker.ShowDialog()==Forms.DialogResult.OK)Location(picker.SelectedPath);
                }
            };
            Ui<Button>("Primary").Click+=Start;
            Ui<Button>("Cancel").Click+=(a,b)=>window.Close();
            window.Closing+=(a,b)=>b.Cancel=busy;
            window.ShowDialog();return complete?0:1;
        } catch(Exception e){MessageBox.Show(e.Message,"STS Masaüstü Kurulumu");return 2;}
    }
}

// LaundryExpedição — aplicativo desktop (Tauri 2).
//
// Responsabilidades do processo nativo:
//   1. Garantir instância única (focar a janela existente).
//   2. Preparar a pasta de dados do usuário (%LOCALAPPDATA%\LaundryExpedicao).
//   3. Migrar o banco SQLite local (com backup) antes de abrir a interface.
//   4. Iniciar, sem janelas de console, os serviços filhos:
//        - servidor PHP (php -S 127.0.0.1:<porta livre>)  → interface
//        - serviço de sincronização SQLite ⇄ MySQL (PHP CLI)
//      Todos ficam num Job Object do Windows: se o aplicativo terminar (inclusive
//      por falha), o Windows encerra os filhos — nada fica órfão.
//   5. Verificar a saúde do backend e então navegar a janela para a aplicação.
//   6. Supervisionar os serviços e reiniciá-los se caírem.
//   7. Com duas telas, abrir o Farol da Expedição numa janela própria na segunda (a televisão).
//   8. Encerrar os serviços ao fechar.

#![cfg_attr(not(debug_assertions), windows_subsystem = "windows")]

use std::fs::{self, OpenOptions};
use std::io::{Read, Write};
use std::net::{TcpListener, TcpStream};
use std::os::windows::io::AsRawHandle;
use std::os::windows::process::CommandExt;
use std::path::{Path, PathBuf};
use std::process::{Child, Command, Stdio};
use std::sync::atomic::{AtomicBool, Ordering};
use std::sync::{Arc, Mutex};
use std::thread;
use std::time::{Duration, Instant};

use tauri::{AppHandle, Manager, Monitor, PhysicalPosition, RunEvent, Url, WebviewUrl, WebviewWindow, WebviewWindowBuilder, WindowEvent};

const CREATE_NO_WINDOW: u32 = 0x0800_0000;
const APP_DIR_NAME: &str = "LaundryExpedicao";
// Libera a sirene e a voz do Farol sem exigir um toque. A segunda opção repete o padrão do Tauri, que deixa de
// valer quando se usa additional_browser_args. As duas janelas precisam das MESMAS opções (mesmo perfil do WebView2).
const BROWSER_ARGS: &str = "--autoplay-policy=no-user-gesture-required --disable-features=msWebOOUI,msPdfOOUI,msSmartScreenProtection";
/// Existe na pasta de dados quando o TI trocou as telas (pesagem na segunda, Farol na principal).
const TELAS_TROCADAS: &str = "telas-trocadas";

// ─────────────────────────────────────────────────────────────────────
//  Log do launcher
// ─────────────────────────────────────────────────────────────────────
fn now_str() -> String {
    use windows_sys::Win32::System::SystemInformation::GetLocalTime;
    let mut t = unsafe { std::mem::zeroed() };
    unsafe { GetLocalTime(&mut t) };
    format!("{:04}-{:02}-{:02} {:02}:{:02}:{:02}", t.wYear, t.wMonth, t.wDay, t.wHour, t.wMinute, t.wSecond)
}

fn log_line(logs: &Path, msg: &str) {
    let path = logs.join("launcher.log");
    if fs::metadata(&path).map(|m| m.len() > 1_048_576).unwrap_or(false) {
        let _ = fs::rename(&path, logs.join("launcher.log.1"));
    }
    if let Ok(mut f) = OpenOptions::new().create(true).append(true).open(&path) {
        let _ = writeln!(f, "[{}] {}", now_str(), msg);
    }
}

// ─────────────────────────────────────────────────────────────────────
//  Job Object: filhos morrem junto com o aplicativo
// ─────────────────────────────────────────────────────────────────────
struct Job(usize);

impl Job {
    fn new() -> Option<Job> {
        use windows_sys::Win32::System::JobObjects::*;
        unsafe {
            let h = CreateJobObjectW(std::ptr::null(), std::ptr::null());
            if h.is_null() {
                return None;
            }
            let mut info: JOBOBJECT_EXTENDED_LIMIT_INFORMATION = std::mem::zeroed();
            info.BasicLimitInformation.LimitFlags = JOB_OBJECT_LIMIT_KILL_ON_JOB_CLOSE;
            SetInformationJobObject(
                h,
                JobObjectExtendedLimitInformation,
                &info as *const _ as *const core::ffi::c_void,
                std::mem::size_of::<JOBOBJECT_EXTENDED_LIMIT_INFORMATION>() as u32,
            );
            Some(Job(h as usize))
        }
    }

    fn assign(&self, child: &Child) {
        use windows_sys::Win32::System::JobObjects::AssignProcessToJobObject;
        unsafe {
            AssignProcessToJobObject(self.0 as _, child.as_raw_handle() as _);
        }
    }
}

// ─────────────────────────────────────────────────────────────────────
//  Serviços filhos
// ─────────────────────────────────────────────────────────────────────
#[derive(Clone, Copy, PartialEq, Debug)]
enum Kind {
    Web,
    Sync,
}

impl Kind {
    fn name(self) -> &'static str {
        match self {
            Kind::Web => "servidor web (PHP)",
            Kind::Sync => "sincronização",
        }
    }
    fn log_file(self) -> &'static str {
        match self {
            Kind::Web => "php-server.log",
            Kind::Sync => "sync-worker.out.log",
        }
    }
}

struct Managed {
    kind: Kind,
    child: Child,
    restarts: Vec<Instant>,
}

struct Services {
    res_dir: PathBuf,
    app_dir: PathBuf,
    data_dir: PathBuf,
    logs: PathBuf,
    /// Token de sessão da interface: só a WebView deste aplicativo acessa a API local.
    ui_token: String,
    tz: String,
    web_port: Mutex<u16>,
    children: Mutex<Vec<Managed>>,
    job: Option<Job>,
    shutting_down: AtomicBool,
}

impl Services {
    fn php(&self) -> PathBuf {
        self.res_dir.join("php").join("php.exe")
    }

    fn php_base_args(&self) -> Vec<String> {
        let php_dir = self.res_dir.join("php");
        vec![
            "-c".into(),
            php_dir.join("php.ini").display().to_string(),
            "-d".into(),
            format!("extension_dir={}", php_dir.join("ext").display()),
            "-d".into(),
            format!("error_log={}", self.logs.join("php-error.log").display()),
        ]
    }

    fn command(&self, program: &Path, args: &[String], log: &str) -> std::io::Result<Command> {
        let out = OpenOptions::new().create(true).append(true).open(self.logs.join(log))?;
        let err = out.try_clone()?;
        let mut cmd = Command::new(program);
        cmd.args(args)
            .current_dir(&self.app_dir)
            .env("LE_DATA_DIR", &self.data_dir)
            .env("LE_TZ", &self.tz)
            .stdin(Stdio::null())
            .stdout(Stdio::from(out))
            .stderr(Stdio::from(err))
            .creation_flags(CREATE_NO_WINDOW);
        Ok(cmd)
    }

    fn spawn(&self, kind: Kind) -> std::io::Result<Child> {
        let (program, args) = match kind {
            Kind::Web => {
                let port = *self.web_port.lock().unwrap();
                let mut a = self.php_base_args();
                a.extend([
                    "-S".into(),
                    format!("127.0.0.1:{port}"),
                    "-t".into(),
                    self.app_dir.display().to_string(),
                    self.app_dir.join("router.php").display().to_string(),
                ]);
                (self.php(), a)
            }
            Kind::Sync => {
                let mut a = self.php_base_args();
                a.push(self.app_dir.join("Services").join("Sync").join("worker.php").display().to_string());
                (self.php(), a)
            }
        };
        let mut cmd = self.command(&program, &args, kind.log_file())?;
        if kind == Kind::Web {
            cmd.env("LE_UI_TOKEN", &self.ui_token);
        }
        let child = cmd.spawn()?;
        if let Some(job) = &self.job {
            job.assign(&child);
        }
        log_line(&self.logs, &format!("Iniciado: {} (pid {})", kind.name(), child.id()));
        Ok(child)
    }

    fn start(&self, kind: Kind) -> Result<(), String> {
        let child = self.spawn(kind).map_err(|e| format!("Falha ao iniciar {}: {e}", kind.name()))?;
        self.children.lock().unwrap().push(Managed { kind, child, restarts: vec![] });
        Ok(())
    }

    /// Migração do banco (bloqueante) antes de abrir a interface.
    fn migrate(&self) -> Result<(), String> {
        let mut args = self.php_base_args();
        args.push(self.app_dir.join("Services").join("Database").join("cli.php").display().to_string());
        args.push("migrate".into());
        let mut child = self
            .command(&self.php(), &args, "migrate.log")
            .and_then(|mut c| c.spawn())
            .map_err(|e| format!("Não foi possível executar o PHP empacotado: {e}"))?;
        if let Some(job) = &self.job {
            job.assign(&child);
        }
        let deadline = Instant::now() + Duration::from_secs(180);
        loop {
            match child.try_wait() {
                Ok(Some(st)) if st.success() => return Ok(()),
                Ok(Some(st)) => return Err(format!("A atualização do banco local falhou (código {:?}). Veja migrate.log.", st.code())),
                Ok(None) if Instant::now() > deadline => {
                    let _ = child.kill();
                    return Err("A atualização do banco local excedeu o tempo limite.".into());
                }
                Ok(None) => thread::sleep(Duration::from_millis(100)),
                Err(e) => return Err(e.to_string()),
            }
        }
    }

    fn health_ok(&self, port: u16) -> bool {
        let addr = format!("127.0.0.1:{port}");
        let Ok(mut s) = TcpStream::connect_timeout(&addr.parse().unwrap(), Duration::from_millis(500)) else {
            return false;
        };
        let _ = s.set_read_timeout(Some(Duration::from_secs(5)));
        let req = format!(
            "GET /api/app/health HTTP/1.0\r\nHost: {addr}\r\nX-LE-Token: {}\r\nConnection: close\r\n\r\n",
            self.ui_token
        );
        if s.write_all(req.as_bytes()).is_err() {
            return false;
        }
        let mut buf = String::new();
        let _ = s.read_to_string(&mut buf);
        buf.starts_with("HTTP/1.") && buf.contains(" 200 ") && buf.contains("laundry-expedicao")
    }

    fn wait_web(&self, timeout: Duration) -> bool {
        let port = *self.web_port.lock().unwrap();
        let deadline = Instant::now() + timeout;
        while Instant::now() < deadline {
            if self.health_ok(port) {
                return true;
            }
            // Se o processo já morreu (ex.: porta ocupada), não adianta esperar.
            if let Some(m) = self.children.lock().unwrap().iter_mut().find(|m| m.kind == Kind::Web) {
                if let Ok(Some(_)) = m.child.try_wait() {
                    return false;
                }
            }
            thread::sleep(Duration::from_millis(150));
        }
        false
    }

    fn stop(&self, kind: Kind) {
        let mut list = self.children.lock().unwrap();
        list.retain_mut(|m| {
            if m.kind == kind {
                let _ = m.child.kill();
                let _ = m.child.wait();
                false
            } else {
                true
            }
        });
    }

    fn shutdown(&self) {
        if self.shutting_down.swap(true, Ordering::SeqCst) {
            return;
        }
        log_line(&self.logs, "Encerrando serviços…");
        let mut list = self.children.lock().unwrap();
        for m in list.iter_mut() {
            let _ = m.child.kill();
        }
        for m in list.iter_mut() {
            let _ = m.child.wait();
        }
        list.clear();
        log_line(&self.logs, "Aplicativo encerrado.");
    }

    /// Reinicia serviços que caíram (máx. 5 reinícios por minuto cada).
    fn supervise(&self, app: &AppHandle) {
        let mut give_up: Vec<Kind> = vec![];
        {
            let mut list = self.children.lock().unwrap();
            for m in list.iter_mut() {
                if self.shutting_down.load(Ordering::SeqCst) {
                    return;
                }
                if let Ok(Some(status)) = m.child.try_wait() {
                    m.restarts.retain(|t| t.elapsed() < Duration::from_secs(60));
                    log_line(&self.logs, &format!("{} terminou inesperadamente ({status}).", m.kind.name()));
                    if m.restarts.len() >= 5 {
                        give_up.push(m.kind);
                        continue;
                    }
                    match self.spawn(m.kind) {
                        Ok(c) => {
                            m.child = c;
                            m.restarts.push(Instant::now());
                        }
                        Err(e) => log_line(&self.logs, &format!("Falha ao reiniciar {}: {e}", m.kind.name())),
                    }
                }
            }
            list.retain(|m| !give_up.contains(&m.kind));
        }
        for k in give_up {
            let msg = format!("O serviço de {} parou repetidamente. Reinicie o aplicativo; detalhes em {}.", k.name(), self.logs.display());
            log_line(&self.logs, &msg);
            if k == Kind::Web {
                if let Some(w) = app.get_webview_window("main") {
                    show_error(&w, &msg);
                }
            }
        }
    }
}

// ─────────────────────────────────────────────────────────────────────
//  Utilidades
// ─────────────────────────────────────────────────────────────────────
fn free_port() -> Option<u16> {
    TcpListener::bind("127.0.0.1:0").ok().and_then(|l| l.local_addr().ok()).map(|a| a.port())
}

/// Remove o prefixo "\\?\" (caminho verbatim) que o Tauri pode devolver:
/// o PHP não aceita esse formato e encerra com violação de acesso.
fn normal_path(p: PathBuf) -> PathBuf {
    let s = p.display().to_string();
    if let Some(rest) = s.strip_prefix(r"\\?\UNC\") {
        PathBuf::from(format!(r"\\{rest}"))
    } else if let Some(rest) = s.strip_prefix(r"\\?\") {
        PathBuf::from(rest)
    } else {
        p
    }
}

fn random_token() -> String {
    let mut b = [0u8; 24];
    getrandom::getrandom(&mut b).expect("RNG do sistema indisponível");
    b.iter().map(|x| format!("{x:02x}")).collect()
}

/// Pasta de dados: portátil (data\ ao lado do .exe, se existir portable.flag),
/// LE_DATA_DIR (desenvolvimento) ou %LOCALAPPDATA%\LaundryExpedicao.
fn data_dir() -> PathBuf {
    if let Ok(exe) = std::env::current_exe() {
        if let Some(dir) = exe.parent() {
            if dir.join("portable.flag").exists() {
                return normal_path(dir.join("data"));
            }
        }
    }
    if let Ok(d) = std::env::var("LE_DATA_DIR") {
        return PathBuf::from(d);
    }
    let base = std::env::var("LOCALAPPDATA").map(PathBuf::from).unwrap_or_else(|_| std::env::temp_dir());
    base.join(APP_DIR_NAME)
}

fn show_error(w: &WebviewWindow, msg: &str) {
    let js = format!("window.leError && window.leError({})", serde_json::to_string(msg).unwrap_or_default());
    let _ = w.eval(&js);
}

/// A WebView só navega para a própria aplicação local (bloqueia sites externos).
fn is_allowed_nav(url: &Url, services: &Services) -> bool {
    match url.scheme() {
        "tauri" | "about" | "data" => true,
        "http" | "https" if url.host_str() == Some("tauri.localhost") => true,
        "http" => {
            let port = *services.web_port.lock().unwrap();
            url.host_str() == Some("127.0.0.1") && url.port() == Some(port)
        }
        _ => false,
    }
}

// ─────────────────────────────────────────────────────────────────────
//  Comandos chamados pela interface
// ─────────────────────────────────────────────────────────────────────
/// Botão "Sair" das configurações: encerra o aplicativo e os serviços.
#[tauri::command]
fn exit_app(app: AppHandle) {
    if let Some(s) = app.try_state::<Arc<Services>>() {
        log_line(&s.logs, "Saída solicitada pelo botão Sair.");
    }
    app.exit(0);
}

/// Botão "Farol" da pesagem: true se o Farol está na segunda tela; false = só há uma tela (a página abre o Farol nela).
#[tauri::command]
fn abrir_farol(app: AppHandle) -> bool {
    match app.get_webview_window("farol") {
        Some(w) => w.show().is_ok(),
        None => false,
    }
}

/// Configurações: troca qual tela fica com a pesagem e qual fica com o Farol. false = só há uma tela.
#[tauri::command]
fn trocar_telas(app: AppHandle, services: tauri::State<'_, Arc<Services>>) -> bool {
    if app.available_monitors().map(|m| m.len()).unwrap_or(0) < 2 {
        return false;
    }
    let f = services.data_dir.join(TELAS_TROCADAS);
    if f.exists() { fs::remove_file(&f).is_ok() } else { fs::write(&f, "1").is_ok() }
}

// ─────────────────────────────────────────────────────────────────────
//  Duas telas: pesagem numa, Farol na outra
// ─────────────────────────────────────────────────────────────────────
/// (tela da pesagem, tela do Farol). A pesagem fica na principal do Windows, a não ser que o TI tenha trocado.
fn telas(app: &AppHandle, trocadas: bool) -> (Option<Monitor>, Option<Monitor>) {
    let todas = app.available_monitors().unwrap_or_default();
    let principal = app.primary_monitor().ok().flatten().or_else(|| todas.first().cloned());
    let outra = todas.into_iter().find(|m| principal.as_ref().map(|p| p.position() != m.position()).unwrap_or(true));
    if trocadas && outra.is_some() { (outra, principal) } else { (principal, outra) }
}

fn tela_cheia_em(w: &WebviewWindow, m: &Monitor) {
    let p = m.position();
    let _ = w.set_fullscreen(false);
    let _ = w.set_position(PhysicalPosition::new(p.x + 40, p.y + 40));
    let _ = w.set_fullscreen(true);
}

/// Chamado a cada 2 s. Só mexe nas janelas quando as telas mudam (TV ligada, desligada, outra resolução, troca) ou se o Farol foi fechado.
fn ajustar_telas(app: &AppHandle, services: &Arc<Services>, vista: &mut String) {
    let (pesagem, tv) = telas(app, services.data_dir.join(TELAS_TROCADAS).exists());
    let desc = |m: &Option<Monitor>| m.as_ref().map(|m| format!("{}x{} em {},{}", m.size().width, m.size().height, m.position().x, m.position().y)).unwrap_or_else(|| "nenhuma".into());
    let agora = format!("pesagem {} | Farol {}", desc(&pesagem), desc(&tv));
    let mudou = agora != *vista;
    let aberta = app.get_webview_window("farol");
    if !mudou && (tv.is_none() || aberta.is_some()) {
        return;
    }
    if mudou {
        log_line(&services.logs, &format!("Telas: {agora}"));
        *vista = agora;
        // Fecha antes de tudo: sem a TV, o Windows joga a janela do Farol por cima da pesagem.
        if let Some(w) = aberta {
            let _ = w.destroy();
            for _ in 0..40 {
                if app.get_webview_window("farol").is_none() { break; }
                thread::sleep(Duration::from_millis(50));
            }
        }
        if let (Some(w), Some(m)) = (app.get_webview_window("main"), &pesagem) {
            let ja_esta = w.current_monitor().ok().flatten().map(|a| a.position() == m.position()).unwrap_or(false);
            if !ja_esta || tv.is_none() {
                tela_cheia_em(&w, m);
            }
        }
    }
    let Some(tv) = tv else { return };
    let port = *services.web_port.lock().unwrap();
    let Ok(url) = format!("http://127.0.0.1:{port}/farol?tv=1&le_token={}", services.ui_token).parse::<Url>() else { return };
    let nav = services.clone();
    let criada = WebviewWindowBuilder::new(app, "farol", WebviewUrl::External(url))
        .title("Farol da Expedição")
        .inner_size(1024.0, 680.0)
        .visible(false)
        .focused(false)
        .skip_taskbar(true)
        .additional_browser_args(BROWSER_ARGS)
        .on_navigation(move |u| is_allowed_nav(u, &nav))
        .build();
    match criada {
        Ok(w) => {
            tela_cheia_em(&w, &tv);
            let _ = w.show();
            // O teclado continua na pesagem.
            if let Some(m) = app.get_webview_window("main") {
                let _ = m.set_focus();
            }
        }
        Err(e) => log_line(&services.logs, &format!("Não abriu o Farol na segunda tela: {e}")),
    }
}

// ─────────────────────────────────────────────────────────────────────
//  Inicialização
// ─────────────────────────────────────────────────────────────────────
fn boot(app: AppHandle, services: Arc<Services>) {
    let main = app.get_webview_window("main").expect("janela principal");
    let fail = |msg: String| {
        log_line(&services.logs, &format!("ERRO: {msg}"));
        show_error(&main, &format!("{msg}\n\nLogs: {}", services.logs.display()));
    };

    if !services.php().exists() {
        return fail(format!("Componente PHP não encontrado ({}). Reinstale o aplicativo.", services.php().display()));
    }
    if !services.app_dir.join("router.php").exists() {
        return fail(format!("Arquivos da aplicação não encontrados em {}.", services.app_dir.display()));
    }

    if let Err(e) = services.migrate() {
        return fail(e);
    }

    // Servidor web: tenta até 3 portas (trata porta ocupada / corrida).
    let mut web_ok = false;
    for attempt in 1..=3 {
        if let Err(e) = services.start(Kind::Web) {
            return fail(e);
        }
        if services.wait_web(Duration::from_secs(20)) {
            web_ok = true;
            break;
        }
        log_line(&services.logs, &format!("Servidor web não respondeu (tentativa {attempt}); trocando de porta."));
        services.stop(Kind::Web);
        *services.web_port.lock().unwrap() = free_port().unwrap_or(0);
    }
    if !web_ok {
        return fail("O servidor da aplicação não iniciou.".into());
    }

    if let Err(e) = services.start(Kind::Sync) {
        // A operação local continua mesmo sem sincronização.
        log_line(&services.logs, &e);
    }

    let port = *services.web_port.lock().unwrap();
    let base = format!("http://127.0.0.1:{port}");
    log_line(&services.logs, &format!("Aplicação disponível em {base}"));
    // O token vai na URL só nesta primeira navegação; o servidor o troca por um cookie
    // HttpOnly/SameSite=Strict e redireciona para /home sem o parâmetro.
    match format!("{base}/home?le_token={}", services.ui_token).parse::<Url>() {
        Ok(url) => {
            if let Err(e) = main.navigate(url) {
                return fail(format!("Falha ao abrir a interface: {e}"));
            }
        }
        Err(e) => return fail(e.to_string()),
    }

    // Supervisão
    let sup = services.clone();
    thread::spawn(move || {
        let mut telas_vistas = String::new();
        while !sup.shutting_down.load(Ordering::SeqCst) {
            ajustar_telas(&app, &sup, &mut telas_vistas);
            thread::sleep(Duration::from_secs(2));
            sup.supervise(&app);
        }
    });
}

fn main() {
    let data = data_dir();
    let logs = data.join("logs");
    let _ = fs::create_dir_all(&logs);
    log_line(&logs, &format!("LaundryExpedição {} iniciando", env!("CARGO_PKG_VERSION")));

    let app = tauri::Builder::default()
        .plugin(tauri_plugin_single_instance::init(|app, _args, _cwd| {
            if let Some(w) = app.get_webview_window("main") {
                let _ = w.unminimize();
                let _ = w.show();
                let _ = w.set_focus();
            }
        }))
        .invoke_handler(tauri::generate_handler![exit_app, abrir_farol, trocar_telas])
        .setup(move |app| {
            let res_dir = normal_path(
                std::env::var("LE_RES_DIR")
                    .map(PathBuf::from)
                    .unwrap_or_else(|_| app.path().resource_dir().expect("pasta de recursos")),
            );
            let app_dir = normal_path(std::env::var("LE_APP_DIR").map(PathBuf::from).unwrap_or_else(|_| res_dir.join("app")));
            let tz = iana_time_zone::get_timezone().unwrap_or_else(|_| "America/Sao_Paulo".into());

            let services = Arc::new(Services {
                res_dir,
                app_dir,
                data_dir: data.clone(),
                logs: logs.clone(),
                ui_token: random_token(),
                tz: tz.clone(),
                web_port: Mutex::new(free_port().unwrap_or(0)),
                children: Mutex::new(vec![]),
                job: Job::new(),
                shutting_down: AtomicBool::new(false),
            });
            log_line(&logs, &format!("Dados: {} | Fuso: {tz} | Recursos: {}", data.display(), services.res_dir.display()));
            app.manage(services.clone());

            let nav = services.clone();
            let window = WebviewWindowBuilder::new(app, "main", WebviewUrl::App("index.html".into()))
                .title("LaundryExpedição")
                .inner_size(1366.0, 820.0)
                .min_inner_size(1024.0, 680.0)
                .fullscreen(true)
                .additional_browser_args(BROWSER_ARGS)
                .on_navigation(move |u| is_allowed_nav(u, &nav))
                .build()?;

            // Fechar a janela principal encerra o aplicativo (e os serviços).
            let handle = app.handle().clone();
            window.on_window_event(move |e| {
                if let WindowEvent::CloseRequested { .. } = e {
                    handle.exit(0);
                }
            });

            let handle = app.handle().clone();
            thread::spawn(move || boot(handle, services));
            Ok(())
        })
        .build(tauri::generate_context!())
        .expect("falha ao criar o aplicativo");

    app.run(|app, event| {
        if let RunEvent::Exit = event {
            if let Some(s) = app.try_state::<Arc<Services>>() {
                s.shutdown();
            }
        }
    });
}

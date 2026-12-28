fn main() {
    // Declara os comandos do aplicativo para que possam ser liberados por permissão
    // (necessário porque a interface é servida pelo PHP local em 127.0.0.1).
    tauri_build::try_build(
        tauri_build::Attributes::new()
            .app_manifest(tauri_build::AppManifest::new().commands(&["open_window", "exit_app"])),
    )
    .expect("falha ao gerar o manifesto do aplicativo");
}

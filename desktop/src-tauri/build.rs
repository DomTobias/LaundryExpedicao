fn main() {
    // Declara o comando do aplicativo para que possa ser liberado por permissão
    // (necessário porque a interface é servida pelo PHP local em 127.0.0.1).
    tauri_build::try_build(
        tauri_build::Attributes::new()
            .app_manifest(tauri_build::AppManifest::new().commands(&["exit_app", "abrir_farol", "trocar_telas"])),
    )
    .expect("falha ao gerar o manifesto do aplicativo");
}

; Hooks do instalador NSIS gerado pelo Tauri para o LaundryExpedicao.
; Referência: https://v2.tauri.app/distribute/windows-installer/#using-a-hook
;
; Este instalador NÃO mexe em nenhum outro programa. Em especial, não desinstala nem altera
; o LaundryProduction, que pode estar instalado no mesmo computador. Por isso o
; NSIS_HOOK_PREINSTALL fica vazio.
;
; Os dados do usuário (%LOCALAPPDATA%\LaundryExpedicao: banco, configuração, backups e logs)
; não são removidos na desinstalação, para não perder lançamentos ainda não enviados.

; ── Identidade visual (mesmas cores do aplicativo) ─────────────────────
; Fundo #F2F2F2 e texto #0D2B2B como a interface; imagens geradas por
; desktop/scripts/installer-art.ps1 (teal #00A4A7 com o caminhão do ícone).
!define MUI_BGCOLOR "F2F2F2"
!define MUI_TEXTCOLOR "0D2B2B"
!define MUI_HEADERIMAGE_RIGHT

!macro NSIS_HOOK_PREINSTALL
!macroend

!macro NSIS_HOOK_POSTINSTALL
!macroend

!macro NSIS_HOOK_PREUNINSTALL
!macroend

!macro NSIS_HOOK_POSTUNINSTALL
  DetailPrint "Os dados do LaundryExpedicao em %LOCALAPPDATA%\LaundryExpedicao foram mantidos."
!macroend

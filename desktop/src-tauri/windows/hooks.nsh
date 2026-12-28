; Hooks do instalador NSIS gerado pelo Tauri para o LaundryProduction.
; Referência: https://v2.tauri.app/distribute/windows-installer/#using-a-hook
;
; A versão 1.0.x era instalada por usuário em "%LOCALAPPDATA%\Programs\Laundry Production".
; A partir da 1.1.0 a instalação é por máquina em "C:\Program Files\LaundryProduction".
; Antes de instalar, a versão antiga do usuário atual é desinstalada silenciosamente para não
; ficarem dois aplicativos e dois conjuntos de atalhos.
;
; Os dados do usuário (%LOCALAPPDATA%\LaundryProduction: banco, configuração, backups e logs)
; NÃO são tocados: o desinstalador antigo não os conhece e este hook não os remove.

; ── Identidade visual (mesmas cores do aplicativo) ─────────────────────
; Fundo #F2F2F2 e texto #0D2B2B como a interface; imagens geradas por
; desktop/scripts/installer-art.py (cards teal #00A4A7 da tela inicial).
; Definidos antes da primeira página, quando o MUI2 aplica os padrões.
!define MUI_BGCOLOR "F2F2F2"
!define MUI_TEXTCOLOR "0D2B2B"
!define MUI_HEADERIMAGE_RIGHT

!macro NSIS_HOOK_PREINSTALL
  Push $R0
  Push $R1
  ReadRegStr $R0 HKCU "Software\Microsoft\Windows\CurrentVersion\Uninstall\Laundry Production" "InstallLocation"
  ${If} $R0 != ""
    ; O Tauri grava o caminho entre aspas.
    StrCpy $R1 $R0 1
    ${If} $R1 == '"'
      StrCpy $R0 $R0 "" 1
      StrCpy $R0 $R0 -1
    ${EndIf}
    ${If} ${FileExists} "$R0\uninstall.exe"
      DetailPrint "Removendo a versão anterior instalada por usuário em $R0"
      ; _?= executa o desinstalador no lugar e espera o término.
      ExecWait '"$R0\uninstall.exe" /S _?=$R0' $R1
      DetailPrint "Desinstalador anterior concluído (código $R1)."
      Delete "$R0\uninstall.exe"
      RMDir "$R0"
    ${EndIf}
  ${EndIf}
  Pop $R1
  Pop $R0
!macroend

!macro NSIS_HOOK_POSTINSTALL
!macroend

!macro NSIS_HOOK_PREUNINSTALL
!macroend

!macro NSIS_HOOK_POSTUNINSTALL
  DetailPrint "Os dados do LaundryProduction em %LOCALAPPDATA%\LaundryProduction foram mantidos."
!macroend

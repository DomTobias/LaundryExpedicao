' iniciar.vbs — inicia o bridge Python sem abrir janela
' Chamado automaticamente pelo PHP via wscript.exe

Dim fso, configFile, configText, config
Dim pythonPath, scriptDir, serverPath

scriptDir  = CreateObject("Scripting.FileSystemObject").GetParentFolderName(WScript.ScriptFullName)
configFile = scriptDir & "\config.json"
serverPath = scriptDir & "\server.py"

' Lê o python_path do config.json
Set fso = CreateObject("Scripting.FileSystemObject")
If fso.FileExists(configFile) Then
    configText  = fso.OpenTextFile(configFile, 1).ReadAll()
    ' Extrai python_path com regex simples
    Dim re
    Set re = New RegExp
    re.Pattern = """python_path""\s*:\s*""([^""]+)"""
    re.Global  = False
    Dim matches
    Set matches = re.Execute(configText)
    If matches.Count > 0 Then
        pythonPath = matches(0).SubMatches(0)
        ' Converte barras duplas escapadas
        pythonPath = Replace(pythonPath, "\\", "\")
    End If
End If

' Fallback: tenta python do PATH
If pythonPath = "" Or Not fso.FileExists(pythonPath) Then
    pythonPath = "python"
End If

' Inicia o server.py sem janela (0 = oculto)
Dim shell
Set shell = CreateObject("WScript.Shell")
shell.Run """" & pythonPath & """ """ & serverPath & """", 0, False

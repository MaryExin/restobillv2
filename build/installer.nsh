; Lightem Pos (npm run dist) installer hooks.
;
; Printer Settings saves to resources\printer.txt and
; resources\printer_categories.json. An "Anyone using this computer" install
; puts them under C:\Program Files, which standard users cannot write (EPERM
; on save), so grant BUILTIN\Users modify on those two files only.
; *S-1-5-32-545 is the Users group SID, so this works on any Windows language.
;
; Installing replaces both files with the bundled defaults. The app keeps a
; copy of the last saved settings in %APPDATA%\lightem_app\config\
; (Electron userData, named from package.json "name"); restore them first.
!macro lightemEditablePrinterFile FILE
  ReadEnvStr $0 APPDATA
  StrCmp $0 "" +4
  IfFileExists "$0\lightem_app\config\${FILE}" 0 +3
  CopyFiles /SILENT "$0\lightem_app\config\${FILE}" "$INSTDIR\resources"
  DetailPrint "Restored saved ${FILE}."
  nsExec::ExecToLog 'icacls "$INSTDIR\resources\${FILE}" /grant *S-1-5-32-545:M'
  Pop $0
!macroend

!macro customInstall
  !insertmacro lightemEditablePrinterFile "printer.txt"
  !insertmacro lightemEditablePrinterFile "printer_categories.json"
!macroend

@echo off
setlocal
REM ==================================================================
REM  ETL zakat_uas (website) -> zakat_dw (data warehouse) lewat Pentaho
REM  Klik dua kali file ini untuk menjalankan seluruh ETL (job Kitchen).
REM ==================================================================

REM --- 1. Folder Pentaho Data Integration (yang berisi Spoon.bat dan Kitchen.bat)
if "%PDI_HOME%"=="" set "PDI_HOME=C:\pentaho\data-integration"

REM --- 2. (Opsional) Java 8 atau 11 untuk Pentaho. Kosongkan jika Pentaho sudah jalan normal.
REM set "PENTAHO_JAVA_HOME=C:\Program Files\Eclipse Adoptium\jdk-11"

REM --- 3. Koneksi MySQL
set "DB_HOST=localhost"
set "DB_PORT=3306"
set "DB_USER=root"
set "DB_PASS="
set "SRC_DB=zakat_uas"
set "DW_DB=zakat_dw"

if not exist "%PDI_HOME%\Kitchen.bat" (
  echo [GAGAL] Kitchen.bat tidak ditemukan di "%PDI_HOME%".
  echo Ubah baris PDI_HOME di file ini ke folder data-integration Pentaho Anda.
  pause
  exit /b 1
)

echo Menjalankan ETL zakat_dw ... (log lengkap: log_etl_terakhir.txt)
set "JOB=%~dp0etl_zakat_dw.kjb"
set "LOG=%~dp0log_etl_terakhir.txt"
if exist "%LOG%" del "%LOG%"
REM Pentaho memanggil Spoon.bat dari foldernya sendiri; pastikan Windows boleh menjalankan file dari folder aktif
set "NoDefaultCurrentDirectoryInExePath="
pushd "%PDI_HOME%"
call "%PDI_HOME%\Kitchen.bat" "/file:%JOB%" /level:Basic "/logfile:%LOG%" "/param:DB_HOST=%DB_HOST%" "/param:DB_PORT=%DB_PORT%" "/param:DB_USER=%DB_USER%" "/param:DB_PASS=%DB_PASS%" "/param:SRC_DB=%SRC_DB%" "/param:DW_DB=%DW_DB%"
popd

REM Kitchen.bat selalu mengembalikan kode 0, jadi hasil dibaca dari log: job sukses hanya jika langkah "Sukses" tercapai.
set "HASIL=1"
if exist "%LOG%" findstr /C:"[Sukses] (result=[true])" "%LOG%" >nul && set "HASIL=0"

echo.
if "%HASIL%"=="0" (
  echo [BERHASIL] Data warehouse zakat_dw sudah diperbarui.
) else (
  echo [GAGAL] ETL tidak selesai. Pesan error dari Pentaho:
  if exist "%LOG%" findstr /C:"ERROR" /C:"doesn't exist" /C:"Access denied" /C:"Communications link failure" "%LOG%"
  echo Data lama di zakat_dw sudah dikosongkan; perbaiki error lalu jalankan ulang file ini.
)
if not "%1"=="/nopause" pause
exit /b %HASIL%

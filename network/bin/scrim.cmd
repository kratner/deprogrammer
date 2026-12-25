@echo off
rem bin\scrim.cmd — runs agent\cli.ts. Put this folder on PATH.
node --no-warnings "%~dp0..\agent\cli.ts" %*

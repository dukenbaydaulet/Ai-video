@echo off
chcp 65001 >nul
title AI Studio - Queue worker
cd /d "D:\OSPanel2\domains\ai-video-studio"
"D:\OSPanel2\modules\php\PHP_8.3\php.exe" -d memory_limit=2048M -d max_execution_time=0 -d curl.cainfo="D:\OSPanel2\domains\ai-video-studio\storage\cacert.pem" -d openssl.cafile="D:\OSPanel2\domains\ai-video-studio\storage\cacert.pem" "D:\OSPanel2\domains\ai-video-studio\artisan" studio:work

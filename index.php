<?php
session_start();
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>提词器1.5 by Romiy </title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            background: #f5f5f7;
            color: #1d1d1f;
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 100vh;
            padding: env(safe-area-inset-top) env(safe-area-inset-right) env(safe-area-inset-bottom) env(safe-area-inset-left);
        }
        
        .container {
            text-align: center;
            max-width: 400px;
            padding: 20px;
        }
        
        h1 {
            margin-bottom: 30px;
            color: #007AFF;
        }
        
        .button-group {
            display: flex;
            flex-direction: column;
            gap: 15px;
        }
        
        .btn {
            display: block;
            padding: 15px 20px;
            background: #007AFF;
            color: white;
            text-decoration: none;
            border-radius: 12px;
            font-size: 18px;
            font-weight: 600;
            transition: background 0.2s;
        }
        
        .btn:hover {
            background: #0056CC;
        }
        
        .btn-controller {
            background: #34C759;
        }
        
        .btn-controller:hover {
            background: #30A14E;
        }
        
        .btn-display {
            background: #FF9500;
        }
        
        .btn-display:hover {
            background: #E68500;
        }
    </style>
</head>
<body>
    <div class="container">
        <h1>提词器系统</h1>
        <div class="button-group">
            <a href="controller.php" class="btn btn-controller">进入主控端</a>
            <a href="display.php" class="btn btn-display">进入被控端</a>
        </div>
    </div>
</body>
</html>
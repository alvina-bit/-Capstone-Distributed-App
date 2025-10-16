<?php
// Fun PHP frontend - "WTF (Where The Function!?)"
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>WTF (Where The Function!?)</title>
    <style>
        body {
            margin: 0;
            height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-direction: column;
            background: radial-gradient(circle at top left, #ff0066, #6600ff);
            font-family: 'Segoe UI', sans-serif;
            color: #fff;
            text-align: center;
            overflow: hidden;
        }
        h1 {
            font-size: 4rem;
            font-weight: bold;
            letter-spacing: 2px;
            text-shadow: 2px 2px 15px rgba(0, 0, 0, 0.4);
            animation: fadeIn 1.5s ease-in-out, glow 3s infinite alternate;
        }
        h2 {
            margin-top: 10px;
            font-size: 1.2rem;
            color: rgba(255, 255, 255, 0.8);
            animation: fadeIn 2s ease-in-out;
        }
        footer {
            position: absolute;
            bottom: 15px;
            width: 100%;
            font-size: 0.9rem;
            color: rgba(255, 255, 255, 0.6);
        }
        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(20px); }
            to { opacity: 1; transform: translateY(0); }
        }
        @keyframes glow {
            from { text-shadow: 0 0 10px #ff00cc; }
            to { text-shadow: 0 0 25px #00ffff; }
        }
    </style>
</head>
<body>
    <h1>WTF 🤯</h1>
    <h2>(Where The Function!?)</h2>
    <footer>Frontend proudly running on port 7012 🚀</footer>
</body>
</html>


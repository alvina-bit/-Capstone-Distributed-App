const express = require('express');
const axios = require('axios');
const app = express();
const port = 7012;
app.use(express.json());
// Home route
app.get('/', (req, res) => {
  res.send(`
<html>
<head>
<title>WTF! Where's The Function!?</title>
<style>
body {
font-family: Arial, sans-serif;
background-color: #121212;
color: #f2f2f2;
text-align: center;
padding-top: 100px;
}
h1 {
color: #00ffcc;
font-size: 2.5rem;
}
p {
color: #ccc;
font-size: 1.2rem;
}
</style>
</head>
<body>
<h1>Welcome to WTF! Where's The Function!?</h1>
<p>Explore Night Life Around You!!!.</p>
</body>
</html>
`);
});
// Example POST route using Axios
app.post('/send', async (req, res) => {
  try {
    const message = req.body.message;
    const response = await axios.post('http://34.130.215.214:5000/send', {
      message
    });
    res.json(response.data);
  } catch (err) {
    res.status(500).send(err.toString());
  }
});
// Example GET route using Axios
app.get('/receive', async (req, res) => {
  try {
    const response = await axios.get('http://34.130.215.214:5000/receive');
    res.json(response.data);
  } catch (err) {
    res.status(500).send(err.toString());
  }
});
app.listen(port, () => console.log(`Frontend running on port ${port} - http://localhost:${port}`));
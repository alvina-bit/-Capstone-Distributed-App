const express = require('express');
const axios = require('axios');
const app = express();
const port = 7012;

app.use(express.json());

app.get('/', (req, res) => {
	res.send("Hello World!");
});

app.post('/send', async (req, res) => {
	const message = req.body.message;
	try {
		const response = await axios.post('http://34.130.215.214:5000/send', { message });
		res.json(response.data);
	} catch (err) {
		res.status(500).send(err.toString());
	}
});

app.get('/receive', async (req, res) => {
	try {
		const response = await axios.get('http://34.130.215.214:5000/receive');
		res.json(response.data);
	} catch (err) {
		res.status(500).send(err.toString());
	}
});

app.listen(port, () => console.log(`Frontend running on port ${port}`))

// backend_2.js
// Backend setup for Frontend
const amqp = require("amqplib");
const express = require("express");
const app = express();
const PORT = 5000
<<<<<<< HEAD
<<<<<<< HEAD
<<<<<<< HEAD
<<<<<<< HEAD
const RABBIT_URL = "amqp://jma88:admin@34.130.75.145:5672";
=======

const RABBIT_URL = "amqp://hayk:it490@34.130.217.219:5672";

>>>>>>> 3fabd3fb39462897df7bc740470c95408104fbdc
=======
const RABBIT_URL = "amqp://jma88:admin@34.130.75.145:5672";
>>>>>>> 927f0d6a7b1452a26ffb69055d7c182aa48cb99f
=======
const RABBIT_URL = "amqp://jma88:admin@34.130.75.145:5672";
>>>>>>> 4056a96523fee386e64b760391875e87d64a056d
=======
const RABBIT_URL = "amqp://jma88:admin@34.130.75.145:5672";
>>>>>>> 060c9f5afd281d112ae96a1a77a0ebc3eb843f7c
async function connectRabbit() {
  try {
    const connection = await amqp.connect(RABBIT_URL);
    const channel = await connection.createChannel();
    const requestQueue = "frontend_to_backend";
    const responseQueue = "backend_to_frontend";
    await channel.assertQueue(requestQueue, {
      durable: false
    });
    await channel.assertQueue(responseQueue, {
      durable: false
    });
    console.log(" Backend connected to RabbitMQ and waiting for messages...");
    // Receiving messages from Frontend
    channel.consume(requestQueue, async (msg) => {
      const received = msg.content.toString();
      console.log(`Received from Frontend: ${received}`);
      const processedMessage = `Processed: ${received.toUpperCase()}`;
      //Send back to Frontend
      channel.sendToQueue(responseQueue, Buffer.from(processedMessage));
      console.log(`sent back to Frontend: ${processedMessage}`);
      channel.ack(msg);
    });
  } catch (err) {
    console.error(" Error connecting to RabbitMQ:", err.message);
  }
}
// Running backend server + RabbitMQ 
connectRabbit();
app.get("/", (req, res) => {
  res.send("Backend server is running");
});
app.listen(PORT, () => {
  console.log(`Backend running on port ${PORT}`);
});
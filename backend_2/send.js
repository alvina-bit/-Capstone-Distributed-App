<<<<<<< HEAD
const amqp = require("amqplib");
const RABBIT_URL = "amqp://jma88:admin@34.130.75.145:5672";
=======
const amqp  = require("amqplib");

const RABBIT_URL = "amqp://Hayk:it490@192.168.194.192:5672";

>>>>>>> 3fabd3fb39462897df7bc740470c95408104fbdc
const requestQueue = "frontend_to_backend";
const responseQueue = "backend_to_frontend";
async function sendMessage() {
  try {
    const connection = await amqp.connect(RABBIT_URL);
    const channel = await connection.createChannel();
    // Making sure queues exist
    await channel.assertQueue(requestQueue, {
      durable: false
    });
    await channel.assertQueue(responseQueue, {
      durable: false
    });
    //The message to send
    const message = "Hello from Frontend";
    console.log(`Sending message to backend: ${message}`);
    channel.sendToQueue(requestQueue, Buffer.from(message));
    // Waiting for reply from backend
    channel.consume(responseQueue, (msg) => {
      if (msg !== null) {
        console.log(`Received reply from backend: ${msg.content.toString()}`);
        channel.ack(msg);
        connection.close();
        process.exit(0);
      }
    });
  } catch (err) {
    console.error(" Error communicating with RabbitMQ:", err);
  }
}
sendMessage();
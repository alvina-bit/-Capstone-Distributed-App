<?php


require_once __DIR__ . '/vendor/autoload.php';
use PhpAmqpLib\Connection\AMQPStreamConnection;
use PhpAmqpLib\Message\AMQPMessage;

$connection = new AMQPStreamConnection('http://34.130.143.24', 5672, 'hayk', 'it490');
$channel = $connection->channel();

$channel->queue_declare('hello', false, false, false, false);

$msg = new AMQPMessage('Hello its Hayk!');
$channel->basic_publish($msg, '', 'hello');

echo " [x] Sent 'Hello its Hayk!'\n";

$channel->close();
$connection->close();

?>

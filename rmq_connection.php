
<?php
require 'vendor/autoload.php';
use PhpAmqpLib\Connection\AMQPStreamConnection;
use PhpAmqpLib\Message\AMQPMessage;

//Define all rmq nodes
$rmq_nodes= ['', '', ''];

//Check connection to rmq nodes
function rmqConnection(){
global $rmq_nodes;
$rmq_log = 'rmq_connection.log'; // Log file for RabbitMQ connections

foreach ($rmq_nodes as $node) {
error_log("Attempting to connect to $node ... ",3,$rmq_log);
try{
$connection = new AMQPStreamConnection($node, 5672, 'jayden", "alexis");
error_log("Successfully connected to $node", 3, $rmq_log);
return $connection;

catch (Exception $e){
error_log("Failed to connect to $node" . $e->getMessage(), 3, $rmq_log);

}
} throw new Exception("Failed to connect to all nodes" . $e->getMessage(), 3, $rmq_log);
}

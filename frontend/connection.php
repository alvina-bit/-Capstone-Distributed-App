<?php

use PhpAmqpLib\Connection\AMQPStreamConnection;
use PhpAmqpLib\Wire\AMQPTable;

/**
 * Connect to RabbitMQ cluster with failover.
 */
function create_rabbit_connection(): AMQPStreamConnection
{
    $hosts = ['rmq1', 'rmq2', 'rmq3', 'rmq4', 'rmq5'];
    $username = 'hayk';
    $password = 'it490';

    foreach ($hosts as $host) {
        try {
            $connection = new AMQPStreamConnection(
                $host,
                5672,
                $username,
                $password,
                '/',
                false,
                'AMQPLAIN',
                null,
                'en_US',
                2.0,   // connection timeout
                2.0,   // read/write timeout
                null,
                false,
                30     // heartbeat
            );

            return $connection;

        } catch (\Throwable $e) {
            // Try next host
        }
    }

    throw new Exception("ERROR: Could not connect to ANY RabbitMQ node.");
}

/**
 * Declare a quorum queue.
 */
function declare_quorum_queue(
    \PhpAmqpLib\Channel\AMQPChannel $channel,
    string $queueName
): void
{
    $args = new AMQPTable([
        'x-queue-type' => 'quorum',
        'x-quorum-initial-group-size' => 5
    ]);

    $channel->queue_declare(
        $queueName,
        false,   // passive
        true,    // durable
        false,   // exclusive
        false,   // auto-delete
        false,   // nowait
        $args
    );
}

<?php

use PhpAmqpLib\Connection\AMQPStreamConnection;
use PhpAmqpLib\Wire\AMQPTable;

/**
 * Try to connect to one of the RabbitMQ nodes and return the first successful connection.
 *
 * @return AMQPStreamConnection
 * @throws Exception
 */
function create_rabbit_connection(): AMQPStreamConnection
{
    $hosts = [
        'rmq1',
        'rmq2',
        'rmq3',
        'rmq4',
        'rmq5',
    ];

    $username = 'hayk';
    $password = 'it490';

    foreach ($hosts as $host) {
        try {
            echo "Trying RabbitMQ node: {$host}...\n";

            // AMQPStreamConnection constructor:
            // (host, port, user, password, vhost,
            //  insist, login_method, login_response, locale,
            //  connection_timeout, read_write_timeout,
            //  context, keepalive, heartbeat)
            $connection = new AMQPStreamConnection(
                $host,
                5672,
                $username,
                $password,
                '/',
                false,          // insist
                'AMQPLAIN',     // login_method
                null,           // login_response
                'en_US',        // locale
                1.0,            // connection_timeout (similar to socket_timeout)
                1.0,            // read_write_timeout
                null,           // context
                false,          // keepalive
                20              // heartbeat
            );

            echo "Connected to {$host}\n";
            return $connection;

        } catch (\Throwable $e) {
            echo "Failed to connect to {$host}: {$e->getMessage()}\n";
        }
    }

    throw new Exception('Could not connect to ANY RabbitMQ node!');
}

/**
 * Declare a quorum queue on the given channel.
 *
 * @param \PhpAmqpLib\Channel\AMQPChannel $channel
 * @param string $queueName
 * @param int $groupSize
 * @return void
 */
function declare_quorum_queue(\PhpAmqpLib\Channel\AMQPChannel $channel, string $queueName, int $groupSize = 5): void
{
    $args = new AMQPTable([
        'x-queue-type'                => 'quorum',
        'x-quorum-initial-group-size' => $groupSize,
    ]);

    // queue_declare(
    //   queue, passive, durable, exclusive, auto_delete,
    //   nowait, arguments
    // )
    $channel->queue_declare(
        $queueName,
        false,   // passive
        true,    // durable
        false,   // exclusive
        false,   // auto_delete
        false,   // nowait
        $args
    );
}

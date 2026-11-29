<?php

declare(strict_types=1);

namespace Zef\Framework\Adapters\Event;

use InvalidArgumentException;
use Zef\Framework\Adapters\Amqp\AmqpContentHeader;
use Zef\Framework\Adapters\Amqp\AmqpFrame;

/**
 * The AMQP-backed delivery store's content carriage's reading
 * half: one answered content, reassembled whole -- the content
 * header frame that announces the body's own size, then the body
 * frames the size bounds, concatenated in the order the broker
 * carried them. A frame that is not the type the half awaited
 * arrives refused with the arrival named: a method frame where
 * the content header was awaited is a broker speaking past the
 * carriage, never a header to guess at; a body that reassembles
 * past the announced size is a carriage that tore, refused
 * rather than trimmed.
 */
final readonly class AmqpDeliveryContent
{
    public function __construct(
        private AmqpDeliveryConnection $amqpDeliveryConnection,
        private AmqpContentHeader $amqpContentHeader = new AmqpContentHeader(),
    ) {
    }

    /**
     * Reassembles one answered content's body bytes.
     *
     * @param int    $channel the channel the content rides
     * @param string $context the context the refusals name
     *
     * @return string the body bytes the frames reassembled
     *
     * @throws InvalidArgumentException when the frames the broker
     *                                  carried are not the carriage the content demands
     */
    public function body(int $channel, string $context): string
    {
        $amqpFrame = $this->frame(
            $channel,
            AmqpFrame::TYPE_CONTENT_HEADER,
            'the content header',
            $context,
        );
        $bodySize = $this->amqpContentHeader->bodySizeOf($amqpFrame->payload());

        $body = '';

        while (mb_strlen($body, '8bit') < $bodySize) {
            $body .= $this->frame(
                $channel,
                AmqpFrame::TYPE_CONTENT_BODY,
                'the content body',
                $context,
            )->payload();
        }

        if (mb_strlen($body, '8bit') !== $bodySize) {
            throw new InvalidArgumentException(
                'The AMQP broker carried a content body of '
                . mb_strlen($body, '8bit') . ' bytes where the content header'
                . ' announced ' . $bodySize . ' -- the carriage is refused'
                . ' whole, never trimmed to fit.',
            );
        }

        return $body;
    }

    /**
     * Awaits one frame of the type the content demands, refusing
     * the arrival the broker answered instead.
     *
     * @throws InvalidArgumentException when the frame is not the
     *                                  type awaited
     */
    private function frame(int $channel, int $type, string $spelling, string $context): AmqpFrame
    {
        $amqpFrame = $this->amqpDeliveryConnection->awaitFrame($channel, $context);

        if ($amqpFrame->type() !== $type) {
            throw new InvalidArgumentException(
                'The AMQP broker answered a ' . $this->typeSpelling($amqpFrame->type())
                . ' frame where ' . $spelling . ' was awaited (' . $context . ').',
            );
        }

        return $amqpFrame;
    }

    /**
     * A frame type's own spelling, for the refusals that name what
     * arrived instead of what was awaited.
     */
    private function typeSpelling(int $type): string
    {
        return $type === AmqpFrame::TYPE_METHOD ? 'method' : (
            $type === AmqpFrame::TYPE_CONTENT_HEADER ? 'content header' : (
                $type === AmqpFrame::TYPE_CONTENT_BODY ? 'content body' : 'heartbeat'
            )
        );
    }
}

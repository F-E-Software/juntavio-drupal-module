<?php

declare(strict_types=1);

namespace Drupal\juntavio_events;

/**
 * A failed Juntavio API request (network, auth, rate limit, bad body).
 *
 * The message is already translated and safe to show to administrators.
 */
class ApiException extends \RuntimeException {

  /**
   * Constructs an ApiException.
   *
   * @param string $message
   *   Human-readable (translated) message.
   * @param string $errorCode
   *   Machine code, e.g. "jv_invalid_key", "jv_network" or "jv_http_500".
   * @param int $status
   *   HTTP status code, or 0 when the API was not reached.
   * @param int $retryAfter
   *   Seconds from the Retry-After header of a 429 response.
   */
  public function __construct(
    string $message,
    protected string $errorCode,
    protected int $status = 0,
    protected int $retryAfter = 0,
  ) {
    parent::__construct($message, $status);
  }

  /**
   * The machine-readable error code.
   */
  public function getErrorCode(): string {
    return $this->errorCode;
  }

  /**
   * The HTTP status, or 0.
   */
  public function getStatus(): int {
    return $this->status;
  }

  /**
   * Seconds to wait before retrying a rate-limited request.
   */
  public function getRetryAfter(): int {
    return $this->retryAfter;
  }

}

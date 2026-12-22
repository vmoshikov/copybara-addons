<?php
namespace Copybara\Publisher;

class ApiException extends \RuntimeException
{
    /** @var int */
    private $httpStatus;
    /** @var string */
    private $errorCode;

    public function __construct($message, $httpStatus = 400, $errorCode = 'bad_request')
    {
        parent::__construct((string) $message);
        $this->httpStatus = (int) $httpStatus;
        $this->errorCode = (string) $errorCode;
    }

    public function getHttpStatus()
    {
        return $this->httpStatus;
    }

    public function getErrorCode()
    {
        return $this->errorCode;
    }
}

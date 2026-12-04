<?php

namespace App\Domain\Exams\ValueObjects;

/** How an exam is sat: نظري، عملي، تطبيقي، إلكتروني، حضوري، أخرى. */
enum DeliveryMode: int
{
    case Theory = 1;
    case Practical = 2;
    case Applied = 3;
    case Electronic = 4;
    case InPerson = 5;
    case Other = 6;
}

<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Apple\Model;

/**
 * Security screening programs of the "*SecurityPrograms" semantic tags.
 *
 * @phpstan-type TransitSecurityProgram 'PKTransitSecurityProgramTSAPreCheck'|'PKTransitSecurityProgramTSAPreCheckTouchlessID'|'PKTransitSecurityProgramOSS'|'PKTransitSecurityProgramITI'|'PKTransitSecurityProgramITD'|'PKTransitSecurityProgramGlobalEntry'|'PKTransitSecurityProgramCLEAR'
 */
enum TransitSecurityProgramEnum: string
{
    case TSA_PRE_CHECK = 'PKTransitSecurityProgramTSAPreCheck';
    case TSA_PRE_CHECK_TOUCHLESS_ID = 'PKTransitSecurityProgramTSAPreCheckTouchlessID';
    case OSS = 'PKTransitSecurityProgramOSS';
    case ITI = 'PKTransitSecurityProgramITI';
    case ITD = 'PKTransitSecurityProgramITD';
    case GLOBAL_ENTRY = 'PKTransitSecurityProgramGlobalEntry';
    case CLEAR = 'PKTransitSecurityProgramCLEAR';
}

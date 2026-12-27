<?php

require_once getenv('SYMCON_STUBS').'/Validator.php';

class ValidationTest extends TestCaseSymconValidation
{
    public function testSuite(): void
    {
        $this->validateLibrary(dirname(__DIR__));
        foreach (glob(__DIR__.'/../*/module.json') as $file) {
            $this->validateModule(dirname($file));
        }
    }
}

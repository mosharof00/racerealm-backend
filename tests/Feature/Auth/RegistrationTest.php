<?php

test('admin accounts cannot be created through public web registration', function (): void {
    $this->get('/register')->assertNotFound();
    $this->post('/register')->assertNotFound();
    $this->assertGuest();
});

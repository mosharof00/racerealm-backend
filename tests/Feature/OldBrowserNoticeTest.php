<?php

it('has a message ready for browsers that cannot run the admin panel', function () {
    $this->withoutVite()
        ->get('/login')
        ->assertOk()
        ->assertSee('id="old-browser" role="alert" style="display: none;', false)
        ->assertSee('Please update your browser');
});

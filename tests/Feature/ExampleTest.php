<?php

test('the site root opens the panel login', function () {
    $response = $this->get('/');

    $response->assertRedirect(route('backend.login'));
});

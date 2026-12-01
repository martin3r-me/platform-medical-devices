package main

import (
	"net/url"
	"testing"
)

func TestCheckSecureURL(t *testing.T) {
	cases := map[string]bool{
		"https://nodera.sovra.health":  true,
		"http://nodera.sovra.health":   false,
		"http://localhost:8000":        true,
		"http://127.0.0.1:8000":        true,
		"http://[::1]:8000":            true,
		"http://192.168.1.10":          false,
		"http://localhost.evil.com":    false,
		"ftp://nodera.sovra.health":    false,
	}
	for raw, ok := range cases {
		u, _ := url.Parse(raw)
		if err := checkSecureURL(u); (err == nil) != ok {
			t.Errorf("%s: want ok=%v, got err=%v", raw, ok, err)
		}
	}
}

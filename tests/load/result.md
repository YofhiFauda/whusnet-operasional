# RESULT BRUSH
     ✗ bukan 5xx
      ↳  99% — ✓ 4968 / ✗ 32
     ✓ ada access_token

     checks.........................: 99.36% ✓ 5038      ✗ 32
     data_received..................: 20 MB  81 kB/s
     data_sent......................: 10 MB  41 kB/s
     http_req_blocked...............: avg=6.4s     min=0s      med=2.42s    max=2m23s p(90)=16.88s   p(95)=17.67s
     http_req_connecting............: avg=2.24s    min=0s      med=579.14ms max=19.9s p(90)=12.88s   p(95)=14.3s
     http_req_duration..............: avg=9.17s    min=0s      med=456.21ms max=2m58s p(90)=10.85s   p(95)=26.31s
       { expected_response:true }...: avg=2.91s    min=44.16ms med=516.89ms max=2m22s p(90)=9.08s    p(95)=14.4s
     http_req_failed................: 29.55% ✓ 1540      ✗ 3670
     http_req_receiving.............: avg=492.43ms min=0s      med=33.98ms  max=2m22s p(90)=301.53ms p(95)=519.19ms
     http_req_sending...............: avg=56.58ms  min=0s      med=104.81µs max=2m20s p(90)=519.78µs p(95)=2.38ms
     http_req_tls_handshaking.......: avg=4.36s    min=0s      med=1.32s    max=2m21s p(90)=14.64s   p(95)=16.4s
     http_req_waiting...............: avg=8.62s    min=0s      med=402.8ms  max=2m58s p(90)=9.92s    p(95)=21.63s
     http_reqs......................: 5210   20.680923/s
     iteration_duration.............: avg=24.44s   min=1.74s   med=17.7s    max=4m11s p(90)=29.27s   p(95)=2m26s
     iterations.....................: 5000   19.847334/s
   ✗ login_duration_ms..............: avg=8.98s    min=0s      med=442.93ms max=2m58s p(90)=10.5s    p(95)=21.61s
     login_limited_429..............: 3415   13.555729/s
     login_ok_200...................: 70     0.277863/s
   ✗ login_server_error_5xx.........: 32     0.127023/s
     vus............................: 12     min=0       max=4004
     vus_max........................: 5000   min=784     max=5000time="2026-11-25T02:15:02Z" level=error msg="failed to handle the end-of-test summary" error="Could not save some summary information:\n\t- could not open 'laporan-k6.html': open laporan-k6.html: permission denied"

running (4m11.9s), 0000/5000 VUs, 5000 complete and 0 interrupted iterations
portal ✓ [ 100% ] 5000 VUs  4m11.9s/5m0s  5000/5000 iters, 1 per VU
time="2026-11-25T02:15:04Z" level=error msg="thresholds on metrics 'login_duration_ms, login_server_error_5xx' have been crossed"


# RESULT RAMP vus=1000 RAMP_MINUTES=5  IMAGE = /tests/load/ramp
 theme: default" source=console
     ✓ bukan 5xx
     ✓ ada access_token

     checks.........................: 100.00% ✓ 115900     ✗ 0
     data_received..................: 17 MB   47 kB/s
     data_sent......................: 17 MB   47 kB/s
     http_req_blocked...............: avg=407.94µs min=78ns   med=365ns   max=1.06s    p(90)=674ns    p(95)=801ns
     http_req_connecting............: avg=206.01µs min=0s     med=0s      max=1.04s    p(90)=0s       p(95)=0s
     http_req_duration..............: avg=625.8ms  min=12.5µs med=45.2ms  max=25.51s   p(90)=1.65s    p(95)=2.47s
       { expected_response:true }...: avg=625.8ms  min=12.5µs med=45.2ms  max=25.51s   p(90)=1.65s    p(95)=2.47s
     http_req_failed................: 0.00%   ✓ 0          ✗ 119422
     http_req_receiving.............: avg=586.15µs min=6.87µs med=56.57µs max=1.57s    p(90)=676.16µs p(95)=1.44ms
     http_req_sending...............: avg=402.26µs min=0s     med=73.22µs max=567.75ms p(90)=195.43µs p(95)=429.43µs
     http_req_tls_handshaking.......: avg=194.94µs min=0s     med=0s      max=239.41ms p(90)=0s       p(95)=0s
     http_req_waiting...............: avg=624.81ms min=0s     med=44.78ms max=25.51s   p(90)=1.65s    p(95)=2.47s
     http_reqs......................: 119422  330.905175/s
     iteration_duration.............: avg=1.67s    min=1.03s  med=1.04s   max=48.76s   p(90)=2.64s    p(95)=3.39s
     iterations.....................: 114123  316.222231/s
   ✓ login_duration_ms..............: avg=602.35ms min=12.5µs med=45.01ms max=25.51s   p(90)=1.63s    p(95)=2.36s
     login_limited_429..............: 112362  311.342695/s
     login_ok_200...................: 1769    4.901704/s
   ✓ login_server_error_5xx.........: 0       0/s
     vus............................: 10      min=0        max=942
     vus_max........................: 943     min=401      max=943 time="2026-11-25T02:45:43Z" level=error msg="failed to handle the end-of-test summary" error="Could not save some summary information:\n\t- could not open 'laporan-k6.html': open laporan-k6.html: permission denied"

running (6m00.9s), 000/943 VUs, 114123 complete and 8 interrupted iterations
portal ✓ [ 100% ] 000/943 VUs  6m0s





# RESULT BRUTE FORCE


  █ THRESHOLDS

    login_server_error_5xx
    ✓ 'count==0' count=0

    login_unexpected_ok_200
    ✓ 'count==0' count=0


  █ TOTAL RESULTS

    checks_total.......: 30      3.954414/s
    checks_succeeded...: 100.00% 30 out of 30
    checks_failed......: 0.00%   0 out of 30

    ✓ request beneran nyampe server
    ✓ password salah gak pernah lolos
    ✓ bukan 5xx

    CUSTOM
    login_limited_429..............: 5      0.659069/s
    login_rejected_401.............: 5      0.659069/s
    login_server_error_5xx.........: 0      0/s
    login_unexpected_ok_200........: 0      0/s

    HTTP
    http_req_duration..............: avg=241.06ms min=90.83ms  med=230.16ms max=461.53ms p(90)=424.26ms p(95)=442.89ms
      { expected_response:true }...: avg=241.06ms min=90.83ms  med=230.16ms max=461.53ms p(90)=424.26ms p(95)=442.89ms
    http_req_failed................: 0.00%  0 out of 10
    http_reqs......................: 10     1.318138/s

    EXECUTION
    iteration_duration.............: avg=758.54ms min=591.58ms med=731.5ms  max=1.08s    p(90)=974.29ms p(95)=1.02s
    iterations.....................: 10     1.318138/s
    vus............................: 1      min=1       max=1
    vus_max........................: 1      min=1       max=1

    NETWORK
    data_received..................: 6.0 kB 797 B/s
    data_sent......................: 3.3 kB 435 B/s




running (0m07.6s), 0/1 VUs, 10 complete and 0 interrupted iterations
bruteforce ✓ [ 100% ] 1 VUs  0m07.6s/5m0s  10/10 shared iters



# RESULT SMOKE
  █ THRESHOLDS

    checks
    ✗ 'rate>0.95' rate=0.00%

    http_req_failed
    ✗ 'rate==0' rate=100.00%


  █ TOTAL RESULTS

    checks_total.......: 40      656.567391/s
    checks_succeeded...: 0.00%   0 out of 40
    checks_failed......: 100.00% 40 out of 40

    ✗ ping 200
      ↳  0% — ✓ 0 / ✗ 20
    ✗ login 200
      ↳  0% — ✓ 0 / ✗ 20

    HTTP
    http_req_duration....: avg=0s      min=0s     med=0s      max=0s      p(90)=0s      p(95)=0s
    http_req_failed......: 100.00% 40 out of 40
    http_reqs............: 40      656.567391/s

    EXECUTION
    iteration_duration...: avg=56.52ms min=52.1ms med=56.47ms max=60.27ms p(90)=59.89ms p(95)=59.93ms
    iterations...........: 20      328.283695/s

    NETWORK
    data_received........: 0 B     0 B/s
    data_sent............: 0 B     0 B/s




running (0m00.1s), 00/20 VUs, 20 complete and 0 interrupted iterations
smoke ✓ [ 100% ] 20 VUs  0m00.1s/3m0s  20/20 iters, 1 per VU
time="2026-11-25T03:33:34Z" level=error msg="thresholds on metrics 'checks, http_req_failed' have been crossed"
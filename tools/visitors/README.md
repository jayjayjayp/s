people.bin: five people of the Microsoft Rocketbox avatar library, with recorded standing motions.
Source: https://github.com/microsoft/Microsoft-Rocketbox
Copyright (c) Microsoft Corporation. MIT License.
exp.js reads the FBX files in a browser and keeps 22 bones; expo.py drives it and writes people.bin.

people2.bin and the steps: the same library, read without a browser.
exp-node.mjs reads an avatar and a motion with three.js in node (children: their own bone lengths, rotations only).
walk.py joins walk_start and walk_stop into a few steps; floor.py turns the sitting-on-a-chair motion into sitting on the floor;
pack.py adds the steps to people.bin and writes people2.bin (two young teenagers, three people sitting on the floor), loaded only by the rooms that have them;
vis.py draws silhouettes, to look at a pose without a browser.
